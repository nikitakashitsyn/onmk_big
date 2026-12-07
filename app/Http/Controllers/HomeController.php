<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamData;
use App\Models\Exercise;
use App\Models\PatientAssignment;
use App\Models\TestGroup;
use App\Models\TestPack;
use App\Models\UserTest;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
//    /**
//     * Create a new controller instance.
//     *
//     * @return void
//     */
//    public function __construct()
//    {
//        $this->middleware('auth');
//    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        if ($user && $request->query('view') !== 'user') {
            if ($user->hasRole(User::ROLE_ADMIN)) {
                return redirect()->route('admin');
            }

            if ($user->hasRole(User::ROLE_DOC)) {
                return redirect()->route('patients_list');
            }
        }

        $doctorAssignments = Auth::check()
            ? PatientAssignment::query()
                ->forPatient(Auth::id())
                ->pending()
                ->whereHas('testGroup')
                ->with(['testGroup', 'doctor'])
                ->queueOrder()
                ->get()
            : collect();
        $nextAssignment = $doctorAssignments->first();
        $hasDoctorAssignments = $doctorAssignments->isNotEmpty();

        UserTest::reassign();
        $testpacks = UserTest::whereUserId(Auth::id())->get();
        $exams = Exam::where('status', 'created')->where('user_id', Auth::id())->get();
        return view('home', [
            'testpacks' => $testpacks,
            'exams' => $exams,
            'exercises' => Exercise::active()->paginate(),
            'doctorAssignments' => $doctorAssignments,
            'nextAssignment' => $nextAssignment,
            'hasDoctorAssignments' => $hasDoctorAssignments,
        ]);
    }

    public function run(Request $request, $testPackId)
    {
        $exam = new Exam();
        $exam->user_id = Auth::id();
        $exam->test_pack_id = $testPackId;
        $exam->status = 'created';
        $exam->save();

        $testPack = TestPack::findOrFail($testPackId);
        foreach ($testPack->tests as $test) {
            $examData = new ExamData();
            $examData->exam_id = $exam->id;
            $examData->test_id = $test->test_id;
            $examData->question = (array)$test->data;
            $examData->answer = [];
            $examData->started_at = 0;
            $examData->ended_at = 0;
            $examData->save();
        }

        return redirect(route('runExam', $exam->id));
    }

    public function runExam(Request $request, $examId)
    {
        $points = 0;
        $errors = 0;
        $result = null;

        $exam = Exam::findOrFail($examId);

        if ($questionId = $request->input('question_id')) {
            $examData = ExamData::where('exam_id', $examId)->findOrFail($request->input('exam_data_id'));
            $currentTest = $examData->test;

            if ($currentTest && $currentTest->type === \App\Models\Test::TYPE_TABLES_SCHULTE) {
                $rawPayload = $request->input('schulte_result') ?? $request->input('answer');
                if (is_string($rawPayload)) {
                    $decoded = json_decode($rawPayload, true);
                    if (is_array($decoded)) {
                        $rawPayload = $decoded;
                    }
                }

                if (is_array($rawPayload) && !empty($rawPayload['completed'])) {
                    $intervals = [];
                    if (!empty($rawPayload['intervals_ms']) && is_iterable($rawPayload['intervals_ms'])) {
                        foreach ($rawPayload['intervals_ms'] as $iv) {
                            if (is_numeric($iv) && (float) $iv >= 0) {
                                $intervals[] = round((float) $iv, 2);
                            }
                        }
                    }

                    $clicks = [];
                    if (!empty($rawPayload['clicks']) && is_iterable($rawPayload['clicks'])) {
                        foreach ($rawPayload['clicks'] as $item) {
                            if (is_array($item) && isset($item['value'], $item['interval_ms'])) {
                                $clicks[] = [
                                    'step' => isset($item['step']) ? (int) $item['step'] : (count($clicks) + 1),
                                    'value' => (int) $item['value'],
                                    'interval_ms' => round(max(0, (float) $item['interval_ms']), 2),
                                    'elapsed_ms' => isset($item['elapsed_ms']) && is_numeric($item['elapsed_ms'])
                                        ? round(max(0, (float) $item['elapsed_ms']), 2)
                                        : null,
                                ];
                            }
                        }
                    }

                    $totalCells = isset($rawPayload['total_cells']) && (int) $rawPayload['total_cells'] > 0
                        ? (int) $rawPayload['total_cells']
                        : max(count($intervals), 36);

                    $totalTimeMs = isset($rawPayload['total_time_ms']) && is_numeric($rawPayload['total_time_ms'])
                        ? round(max(0, (float) $rawPayload['total_time_ms']), 2)
                        : round(array_sum($intervals), 2);

                    $errors = isset($rawPayload['errors']) && is_numeric($rawPayload['errors'])
                        ? max(0, (int) $rawPayload['errors'])
                        : 0;

                    $points = 1;

                    $examData->answer = [
                        'type' => \App\Models\Test::TYPE_TABLES_SCHULTE,
                        'matrix_size' => '6x6',
                        'total_cells' => $totalCells,
                        'completed' => true,
                        'total_time_ms' => $totalTimeMs,
                        'total_time_sec' => round($totalTimeMs / 1000, 3),
                        'avg_interval_ms' => $totalCells > 0 ? round($totalTimeMs / $totalCells, 2) : 0,
                        'errors' => $errors,
                        'intervals_ms' => $intervals,
                        'clicks' => $clicks,
                    ];

                    if ($examData->ended_at == 0) {
                        $examData->ended_at = time();
                    }

                    $examData->elapsed_time = $totalTimeMs > 0
                        ? max(1, (int) round($totalTimeMs / 1000))
                        : (($examData->started_at > 0 && $examData->ended_at > 0)
                            ? max(1, $examData->ended_at - $examData->started_at)
                            : 1);

                    $examData->points = $points;
                    $examData->penalty_points = $errors;
                    $examData->save();
                }
            } else {
                $answer = $request->input('answer') ?? [];
                $examData->answer = $answer;

                $status = false;

                if ($request->input('answer')) {

                    if ($examData->ended_at == 0) {
                        $examData->ended_at = time();
                    }

                    if ($examData->started_at > 0 && $examData->ended_at > 0) {
                        $examData->elapsed_time = $examData->ended_at - $examData->started_at;
                    }

                    $examTest = ExamData::where('exam_id', $examId)->where('ended_at', 0)->first();
                    $test = $examTest ? $examTest->test : $examData->test;

                    $points = 0;
                    $errors = 0;

                    if (!empty($test->data['answers']) && is_iterable($test->data['answers'])) {
                        foreach ($test->data['answers'] as $answerItem) {
                            $mark = (float) (str_replace(',', '.', $answerItem['mark'] ?? 0));

                            if (is_array($request->answer)) {
                                foreach ($request->answer as $a) {
                                    if (isset($answerItem['text']) && $answerItem['text'] === $a) {
                                        if ($mark > 0) {
                                            $points += $mark;
                                        } else {
                                            $errors += 1;
                                        }
                                    }
                                }
                            } else {
                                $isTextMatch = isset($answerItem['text']) && $answerItem['text'] === $request->answer;
                                $isImageMatch = !empty($answerItem['image']) && $answerItem['image'] === $request->answer;

                                if (($isTextMatch || $isImageMatch) && $mark > 0) {
                                    $status = true;
                                    $points += $mark;
                                    break;
                                } else if ($isTextMatch) {
                                    $errors += 1;
                                }
                            }
                        }
                    }
                }

                $examData->points = $points;
                $examData->penalty_points = $errors;

                $examData->save();
            }
        }


        $examTest = ExamData::where('exam_id', $examId)->where('ended_at', 0)->first();

        if ($examTest) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'ok' => true,
                    'completed_exam' => false,
                    'exam_data_id' => isset($examData) ? $examData->id : null,
                    'next_exam_data_id' => $examTest->id,
                    'redirect_url' => route('runExam', $examId),
                ]);
            }

            $test = $examTest->test;

            if (empty($examTest->started_at)) {
                $examTest->update(['started_at' => time()]);
            }

        } else {
            $exam->status = 'ended';
            $exam->update();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'ok' => true,
                    'completed_exam' => true,
                    'exam_data_id' => isset($examData) ? $examData->id : null,
                    'redirect_url' => route('testComplete', $examId),
                ]);
            }

            return redirect(route('testComplete', $examId));
        }

        $answers = !empty($test->data['answers']) ? collect($test->data['answers'])->shuffle() : collect();

        return view('test.view')->with(['model' => $test, 'result' => $result, 'examTest' => $examTest, 'answers' => $answers]);

    }

    public function testComplete(Request $request, $examId)
    {
        $exam = Exam::findOrFail($examId);
        return view('test.complete')->with(['model' => $exam]);
    }

}
