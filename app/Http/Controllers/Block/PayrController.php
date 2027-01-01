<?php

namespace App\Http\Controllers\Block;

use App\Models\Block\Recording;
use App\Models\Block\RecordingAppeal;
use App\Models\Block\RecordingPayReview;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;

class PayrController extends BaseController
{

    /** 区块记录支付
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Http\JsonResponse|\Illuminate\View\View
     * @throws \Exception
     */
    public function Recording(Request $request)
    {
        $id = (int) $request->input('id');
        $user = $this->user->user();
        $recording = Recording::with(['card', 'releaseuser', 'user'])->where("id", $id)->first();
        if ($recording == null) {
            if ($request->ajax()) {
                return $this->error("记录不存在");
            }
            abort(404);
        }

        // 仅买家可提交支付凭证
        if ((int) $recording->uid !== (int) $user->id) {
            if ($request->ajax()) {
                return $this->error("无权操作");
            }
            abort(403);
        }

        if ($recording->releaseuser) {
            $recording['releaseuseridentity'] = $this->identity($recording->releaseuser->id, true);
        }

        $review = RecordingPayReview::where([
            'recording_id' => $id,
            'from_uid' => $recording->release_uid,
            'uid' => $user->id,
        ])->orderByDesc('id')->first();
        if ($review != null) {
            $reviewarr = $review->toArray();
            $reviewarr['image'] = $this->blockService->FullImage($reviewarr['image']);
            $recording['reviewarr'] = $reviewarr;
        }

        if ($request->ajax()) {
            $image = trim((string) $request->input("filepath"));
            if ($image === '') {
                return $this->error("请先上传支付截图");
            }
            try {
                \DB::transaction(function () use ($id, $user, $recording, $image) {
                    $review = RecordingPayReview::where([
                        'recording_id' => $id,
                        'from_uid' => $recording->release_uid,
                        'uid' => $user->id,
                    ])->lockForUpdate()->orderByDesc('id')->first();
                    if ($review == null) {
                        RecordingPayReview::create([
                            'recording_id' => $id,
                            'from_uid' => $recording->release_uid,
                            'uid' => $user->id,
                            'price' => $recording->price,
                            'image' => $image,
                        ]);
                    } else {
                        $review->image = $image;
                        $review->status = 0;
                        $review->fail_reason = '';
                        $review->save();
                    }
                });
            } catch (\Exception $e) {
                return $this->error($e->getMessage() ?: '提交失败');
            }
            return $this->success("提交成功", route("block.record.adopt"));
        }
        return view("payr.recording", ['recording' => $recording]);
    }

    public function appeal(Request $request){
        $id = (int) $request->get("id");
        $user = $this->user->user();
        // 别人中标 但是 没有拥有
        $infirst = Recording::with(['user'])->where([
            'id'=>$id,
            'winbidding' => 1,
            'release_uid'=>$user->id,
            'transfer_status'=>0,
            'userhave'=>0
        ])->first();
        if($infirst != null){
            $infirst->userphone = $infirst->user ? $infirst->user->phone : '';
            $appeal = RecordingAppeal::where([
                'recording_id'=>$id,
                'complaint_uid'=>$user->id,
            ])->orderByDesc('id')->first();
            $infirst->appeal = $appeal ? $appeal->reason : "";
            $infirstArr = $infirst->toArray();
        }else{
            $infirstArr = [
                'hashblock'=>"",
                'price'=>"",
                'userphone'=>"",
                'appeal'=>"",
                'id'=>0
            ];
        }
        if($request->ajax()){
            $reason = trim((string) $request->input("reason"));
            if ($reason === '') {
                return $this->error("申诉原因未填写");
            }
            try {
                \DB::transaction(function () use ($id, $user, $reason) {
                    $recording = Recording::where([
                        'id'=>$id,
                        'winbidding' => 1,
                        'release_uid'=>$user->id,
                        'transfer_status'=>0,
                        'userhave'=>0
                    ])->lockForUpdate()->first();
                    if ($recording == null) {
                        throw new \RuntimeException('记录不存在或不可申诉');
                    }
                    $exists = RecordingAppeal::where([
                        'recording_id'=>$id,
                        'complaint_uid'=>$user->id,
                    ])->lockForUpdate()->first();
                    if ($exists) {
                        return;
                    }
                    RecordingAppeal::create([
                        'recording_id'=>$id,
                        'complaint_uid'=>$user->id,
                        'accused_uid'=>$recording->uid,
                        'reason'=>$reason
                    ]);
                });
            } catch (\Exception $e) {
                return $this->error($e->getMessage() ?: '提交失败');
            }
            return $this->success("提交成功");
        }
        return View::make("payr.appeal",['recording'=>$infirstArr]);
    }

    /**
     * 区块支付详情
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Http\JsonResponse|\Illuminate\View\View
     * @throws \Exception
     */
    public function Recordingdetail(Request $request)
    {
        $id = (int) $request->input('id');
        $user = $this->user->user();
        $recordingModel = Recording::with(['card', 'releaseuser', 'user'])->where("id", $id)->first();
        if ($recordingModel == null) {
            if ($request->ajax()) {
                return $this->error("记录不存在");
            }
            abort(404);
        }
        if ((int) $recordingModel->release_uid !== (int) $user->id) {
            if ($request->ajax()) {
                return $this->error("无权操作");
            }
            abort(403);
        }

        $recording = $recordingModel->toArray();
        $review = RecordingPayReview::where([
            'recording_id' => $id,
        ])->orderBy("id", "desc")->first();
        if ($review) {
            $reviewarr = $review->toArray();
            $reviewarr['image'] = $this->blockService->FullImage($reviewarr['image']);
            $recording['reviewarr'] = $reviewarr;
        }

        if ($request->ajax()) {
            if (!$review) {
                return $this->error("暂无支付凭证");
            }
            $method = $request->input("method");
            if (!in_array($method, ['fail', 'pass'], true)) {
                return $this->error("提交数据有误");
            }
            return $this->$method($review->id);
        }
        return view("payr.recordingdetail", ['recording' => $recording]);
    }

    /**
     * @param $review_id
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    public function fail($review_id)
    {
        $reason = trim((string) request()->input("reason"));
        if ($reason === '') {
            return $this->error("原因未填写");
        }
        try {
            \DB::transaction(function () use ($review_id, $reason) {
                $re = RecordingPayReview::where([
                    "id" => $review_id,
                    'status' => 0
                ])->lockForUpdate()->first();
                if ($re == null) {
                    throw new \RuntimeException("操作失败1");
                }
                $re->status = 2;
                $re->fail_reason = $reason;
                $re->save();
            });
        } catch (\Exception $e) {
            return $this->error($e->getMessage() ?: '操作失败');
        }
        return $this->success("操作成功");
    }

    /**
     * @param $review_id
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    function pass($review_id)
    {
        try {
            \DB::transaction(function () use ($review_id) {
                $re = RecordingPayReview::where([
                    "id" => $review_id,
                    'status' => 0
                ])->lockForUpdate()->first();
                if ($re == null) {
                    throw new \RuntimeException("操作失败1");
                }

                $recording = Recording::where('id', $re->recording_id)->lockForUpdate()->first();
                if ($recording == null) {
                    throw new \RuntimeException("记录不存在");
                }

                Recording::where('id', $re['recording_id'])->update([
                    'userhave' => 1,
                    'userhave_at' => Carbon::now(),
                ]);
                RecordingPayReview::where('id', $review_id)->update([
                    'status' => 1
                ]);
            });
        } catch (\Exception $e) {
            return $this->error($e->getMessage() ?: '操作失败');
        }
        return $this->success("转让成功");
    }

}
