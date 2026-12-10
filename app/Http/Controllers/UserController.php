<?php

namespace App\Http\Controllers;

use App\Models\PatientAssignment;
use App\Models\TestGroup;
use App\Models\User;
use App\Models\UserDoctor;
use App\Models\Exam;
use Cmgmyr\Messenger\Models\Message;
use Cmgmyr\Messenger\Models\Participant;
use Cmgmyr\Messenger\Models\Thread;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;


class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View|\Illuminate\Http\Response
     */
    public function index()
    {
        $users = User::orderBy('id', 'desc')->paginate(25); // Трюк для получения пагинатора
        return view('users.index')->with('model', $users);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Contracts\View\View
     */
    public function show($id)
    {
        $user = User::with(['patients', 'exams.pack'])->findOrFail($id);

        $viewer = Auth::user();
        $isAttendingDoctor = $viewer !== null && $viewer->hasRole(User::ROLE_DOC);
        $isAdmin = $viewer !== null && $viewer->hasRole(User::ROLE_ADMIN);
        $canViewCaregiver = $isAttendingDoctor || $isAdmin;
        $canAssignTasks = $isAttendingDoctor || $isAdmin;

        $caregiver = [
            'name' => null,
            'relation' => null,
            'phone' => null,
            'email' => null,
            'phone_href' => null,
        ];
        $hasCaregiver = false;

        if ($canViewCaregiver) {
            $caregiver = $user->getCaregiver();
            $caregiver['phone_href'] = $this->formatPhoneHref($caregiver['phone']);
            $hasCaregiver = $user->hasCaregiver();
        }

        $testGroups = collect();
        $patientAssignments = collect();

        if ($canAssignTasks) {
            $testGroups = TestGroup::withCount('tests')
                ->orderBy('name')
                ->get();

            $patientAssignments = PatientAssignment::with(['testGroup', 'doctor'])
                ->forPatient($user->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();
        }

        return view('users.show', compact(
            'user',
            'caregiver',
            'hasCaregiver',
            'isAttendingDoctor',
            'canViewCaregiver',
            'canAssignTasks',
            'testGroups',
            'patientAssignments'
        ));
    }

    /**
     * Сохранить персональное назначение упражнения (группы заданий) пациенту.
     */
    public function storeAssignment(Request $request, int $id)
    {
        $viewer = Auth::user();
        if (!$viewer || !$viewer->hasRole(User::ROLE_DOC, User::ROLE_ADMIN)) {
            abort(403);
        }

        $patient = User::findOrFail($id);

        $validated = $request->validate([
            'test_group_id' => ['required', 'integer', 'exists:test_groups,id'],
            'repetitions_total' => ['required', 'integer', 'min:1', 'max:100'],
            'doctor_comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'test_group_id.required' => 'Выберите упражнение для назначения.',
            'test_group_id.integer' => 'Выберите корректное упражнение из списка.',
            'test_group_id.exists' => 'Выбранное упражнение не найдено.',
            'repetitions_total.required' => 'Укажите количество повторений.',
            'repetitions_total.integer' => 'Количество повторений должно быть целым числом.',
            'repetitions_total.min' => 'Количество повторений должно быть не менее :min.',
            'repetitions_total.max' => 'Количество повторений не должно превышать :max.',
            'doctor_comment.max' => 'Комментарий врача не должен превышать :max символов.',
        ]);

        $rawComment = isset($validated['doctor_comment']) ? trim((string) $validated['doctor_comment']) : '';

        PatientAssignment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $viewer->id,
            'test_group_id' => (int) $validated['test_group_id'],
            'repetitions_total' => (int) $validated['repetitions_total'],
            'status' => PatientAssignment::STATUS_PENDING,
            'doctor_comment' => $rawComment !== '' ? $rawComment : null,
        ]);

        Session::flash('success', 'Задание успешно назначено пациенту.');

        return redirect()->back();
    }

    /**
     * Подготовить очищенный номер телефона для tel:-ссылки.
     */
    private function formatPhoneHref(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $stripped = preg_replace('/[^\d+]/', '', $phone);
        if ($stripped === null || $stripped === '') {
            return null;
        }

        $normalized = preg_replace('/(?!^)\+/', '', $stripped);
        if ($normalized === null || !preg_match('/\d/', $normalized)) {
            return null;
        }

        return $normalized;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function doctorsList()
    {
        $user = Auth::user();
        return view('users.doctors_list')->with(['doctors' => $user->doctors]);
    }

    public function patientsList()
    {
        $user = Auth::user();
        return view('users.patients_list')->with(['patients' => $user->patients]);
    }

    public function messageList()
    {
        $threads = Thread::forUser(Auth::id())->get();
        return view('messenger.threads')->with(['threads' => $threads]);
    }

    public function createThread($id)
    {
        if ($thread = Thread::betweenOnly([Auth::id(), $id])->first()) {

        } else {
            $thread = Thread::create([
                'subject' => "request_from_user",
            ]);

            Participant::create([
                'thread_id' => $thread->id,
                'user_id' => Auth::id(),
                //'last_read' => new Carbon(),
            ]);

            // Recipients
            $thread->addParticipant($id);
        }
        return redirect()->route('message.view', ['id' => $thread->id]);
    }

    public function viewThread($id)
    {
        try {
            $thread = Thread::findOrFail($id);
        } catch (ModelNotFoundException $e) {
            Session::flash('danger', 'The thread with ID: ' . $id . ' was not found.');
            return redirect()->route('home');
        }

        $userId = Auth::id();
        $to = null;
        foreach ($thread->participantsUserIds($userId) as $user) {
            if ($user != $userId) {
                $to = User::find($user);
            }
        }


        $thread->markAsRead($userId);

        $messages = $thread->messages->sortByDesc('created_at');
        return view('messenger.show', compact('thread', 'to', 'messages'));
    }

    public function storeMsg(Thread $thread, Request $request)
    {
        // Message
        Message::create([
            'thread_id' => $thread->id,
            'user_id' => Auth::id(),
            'body' => $request['message'],
        ]);

        return redirect()->back();
    }

    public function patientsAttach()
    {
        return view('patients.add');
    }

    public function patientsStore(Request $request)
    {
        $value = trim((string) $request->post('ident', ''));

        // Определяем тип ввода и ищем пациента
        if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($value)])->first();
        } elseif (preg_match('/^\d{6}$/', $value)) {
            $user = User::where('login', '=', $value)->first();
        } else {
            Session::flash('danger', 'Введите корректный email или 6-значный логин пациента.');
            return redirect()->back()->withInput();
        }

        if (!$user) {
            Session::flash('danger', 'Пользователь с таким идентификатором не найден.');
            return redirect()->back()->withInput();
        }

        if ($user->id === Auth::id()) {
            Session::flash('danger', 'Вы не можете добавить самого себя в качестве пациента.');
            return redirect()->back()->withInput();
        }

        if (UserDoctor::where('user_id', '=', $user->id)->where('doctor_id', '=', Auth::id())->first()) {
            Session::flash('danger', 'Этот пациент уже привязан к вам.');
            return redirect()->back()->withInput();
        }

        UserDoctor::create([
            'user_id' => $user->id,
            'doctor_id' => Auth::id(),
            'comment' => $request->post('comment')
        ]);

        return redirect()->route('patients_list');
    }

}
