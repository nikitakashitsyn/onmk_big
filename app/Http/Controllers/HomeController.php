<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamData;
use App\Models\Exercise;
use App\Models\PatientAssignment;
use App\Models\Test;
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

        if ($user && $user->needsQuestionnaireRedirect()) {
            return redirect()->route('welcome');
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
        $user = Auth::user();
        if ($user && $user->needsQuestionnaireRedirect()) {
            return redirect()->route('welcome');
        }

        $exam = new Exam();
        $exam->user_id = Auth::id();
        $exam->test_pack_id = $testPackId;
        $exam->status = 'created';
        $exam->save();

        $testPack = TestPack::with('tests.test')->findOrFail($testPackId);
        foreach ($testPack->tests as $packTest) {
            if (!$packTest->test) {
                continue;
            }
            $examData = new ExamData();
            $examData->exam_id = $exam->id;
            $examData->test_id = $packTest->test_id;
            $examData->question = (array) ($packTest->test->data ?? []);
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

        if ($request->post('question_id')) {
            $submittedAnswer = $request->post('answer');
            $examData = ExamData::where('exam_id', $examId)
                ->findOrFail($request->post('exam_data_id'));
            $test = $examData->test;

            $isSchulte = $test && $test->type === Test::TYPE_TABLES_SCHULTE;
            $hasSubmittedAnswer = $isSchulte
                || ($submittedAnswer !== null && $submittedAnswer !== '' && $submittedAnswer !== []);

            if ($hasSubmittedAnswer) {
                $examData->answer = $submittedAnswer ?? ($isSchulte ? 'skipped' : []);

                if ($examData->ended_at == 0) {
                    $examData->ended_at = time();
                }

                if ($examData->started_at > 0 && $examData->ended_at > 0) {
                    $examData->elapsed_time = $examData->ended_at - $examData->started_at;
                }

                $evaluation = $test
                    ? $test->evaluateAnswer($submittedAnswer)
                    : ['points' => 0.0, 'errors' => 0, 'status' => 'wrong'];

                $points = $evaluation['points'];
                $errors = $evaluation['errors'];
                if ($isSchulte) {
                    $errors = max($errors, (int) $request->post('schulte_errors', 0));
                }

                $examData->points = $points;
                $examData->penalty_points = $errors;
                $examData->save();
            }
        }

        $examTest = null;
        while ($candidate = ExamData::where('exam_id', $examId)->where('ended_at', 0)->first()) {
            if ($candidate->test) {
                $examTest = $candidate;
                break;
            }
            $candidate->update(['ended_at' => time()]);
        }

        if ($examTest) {
            $test = $examTest->test;

            if (empty($examTest->started_at)) {
                $examTest->update(['started_at' => time()]);
            }

        } else {
            $exam->status = 'ended';
            $exam->update();
            return redirect(route('testComplete', $examId));
        }

        $answers = $test->validAnswersCollection()->shuffle();

        return view('test.view')->with(['model' => $test, 'result' => $result, 'examTest' => $examTest, 'answers' => $answers]);

    }

    public function testComplete(Request $request, $examId)
    {
        $exam = Exam::findOrFail($examId);
        return view('test.complete')->with(['model' => $exam]);
    }

}
