<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Test;
use App\Models\TestGroup;
use App\Models\TestPackTest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Input;


class TestController extends Controller
{
    public function destroy($id)
    {
        TestPackTest::where('test_id', $id)->delete();
        if ($test = Test::find($id)) {
            $test->delete();
        }
        return back();
    }

    public function update(Request $request, $id)
    {
        $model = Test::find($id);

        $model->fill($request->all());


        if ($questionImage = ($request->file('data')['question']['uploadfile'] ?? null)) {
            $current = $model->data;
            $current['question']['image'] = '/' . str_replace('public', 'storage', $questionImage->store('public/questions/' . $id));
            $model->data = $current;
        }
//
        if (isset($request->all()['files']['answers'])) {
            foreach ($request->all()['files']['answers'] as $index => $file) {
                if (isset($file['uploadfile'])) {
                    $current = $model->data;
                    $current['answers'][$index]['image'] = '/' . str_replace('public', 'storage', $file['uploadfile']->store('public/questions/' . $id));
                    $model->data = $current;
                }
            }
        }

        $model->save();
        return redirect(route('test-group.show', $model->group_id));
    }

    public function runTest(Test $test, Request $request)
    {
        $result = null;

        $points = 0;
        $errors = 0;

        $submittedAnswer = $request->post('answer');
        if ($request->isMethod('post') && $submittedAnswer !== null && $submittedAnswer !== '' && $submittedAnswer !== []) {
            $evaluation = $test->evaluateAnswer($submittedAnswer);
            $points = $evaluation['points'];
            $errors = $evaluation['errors'];
            if ($test->type === Test::TYPE_TABLES_SCHULTE) {
                $errors = max($errors, (int) $request->post('schulte_errors', 0));
            }
            $result['status'] = $evaluation['status'];
        }

        $answers = $test->validAnswersCollection()->shuffle();

        return view('test.view')->with(['model' => $test, 'result' => $result, 'answers' => $answers, 'points' => $points, 'errors' => $errors]);
    }

    public function checkTest(Request $request)
    {
        return back()->with('success', 'Тест проверен.');
    }

    public function edit($id)
    {
//        $model = Test::find($id);
//
//
//        $data = [];
//        if (isset($model->data['answer'])) {
//            foreach ($model->data['answer'] as $i => $answer) {
//                $data[$i]['answer'] = $answer;
//            }
//        }
//
//        if (isset($model->data['mark'])) {
//            foreach ($model->data['mark'] as $i => $mark) {
//                $data[$i]['mark'] = $mark;
//            }
//        }
//
//        if (isset($model->data['about'])) {
//            foreach ($model->data['about'] as $i => $mark) {
//                $data[$i]['about'] = $mark;
//            }
//        }
//
//        if (empty($data)) {
//            $data = [
//                [], [],
//            ];
//        }
//
//
//        return view('test.edit')->with(['model' => $model, 'data' => $data]);


        $model = Test::find($id);
        return view('test.liveware_form')->with(['model' => $model]);
    }
}
