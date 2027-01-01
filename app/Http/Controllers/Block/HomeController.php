<?php

namespace App\Http\Controllers\Block;


use App\Models\Block\Batche;
use App\Models\Block\Card;
use App\Models\Block\CardSell;
use App\Models\Block\Notice;
use App\Models\Block\Recording;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;


class HomeController extends BaseController
{

    /**
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function index(Request $request)
    {
        return view("home.index");
    }

    /**
     * 首页卡片数据接口（前端负责渲染与倒计时）
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    public function doindex()
    {
        $payload = $this->blockService->CardListPayload();
        // 兼容旧前端字段
        $payload['cardlist'] = $payload['cards'];
        return $this->success("获取数据成功", "", $payload);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    function submit(Request $request)
    {

        $paycurrency = "credit2";

        $user = $this->user->user();

        $inputs = $request->only("index", "type", 'cardsell_id');
        $identity = $this->identity();
        if (!$identity) {
            return $this->error("还没实名认证审核");
        }


        $cardobj = Card::where([
            'id' => $inputs['index']
        ])->first();
        if ($cardobj == null) {
            return $this->error("记录不存在");
        }

        $card = $cardobj->toArray();
        $type = (int) ($inputs['type'] ?? 0);
        $need = $type === 2 ? (float) $card['adopt_price'] : (float) $card['reserve_price'];
        if ((float) $user->$paycurrency < $need) {
            return $this->error("积分不足!");
        }

        if (empty($inputs['cardsell_id'])) {
            return $this->error("没有宠物可领取");
        }

        $now = Carbon::now();
        $begin = Carbon::parse($card['begin_time']);
        $end = Carbon::parse($card['end_time']);
        //预约
        if ($type == 1) {
            if ($now->greaterThanOrEqualTo($begin)) {
                return $this->error("当前时间不可预约");
            }
            if ($now->greaterThan($end)) {
                return $this->error("当前时间不可预约");
            }
            return $this->reservation($card);
        }
        //领养
        if ($type == 2) {
            if ($now->lt($begin) || $now->gt($end)) {
                return $this->error("不在领养时间内");
            }
            return $this->snapup($card);
        }
        return $this->error("非法访问");
    }


    /**
     * 预约
     * @param $card
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    function reservation($card)
    {
        $paycredit = "credit2";
        $cardsell_id = (int) \request()->input("cardsell_id");
        $type = 1;
        $carbon = Carbon::now();
        $user = $this->user->user();
        $cache_key = $carbon->format("Ymd") . "_type_" . $type . "_cardid_" . $card['id'] . "_uid_" . $user->id;
        $cache_value = $card['id'] . "-" . $user->id;
        $cache_ttl = 24 * 60;
        $pay_money = (float) $card['reserve_price'];

        if (Cache::has($cache_key)) {
            return $this->error("您已经预约过了");
        }

        try {
            $result = \DB::transaction(function () use ($card, $user, $cardsell_id, $paycredit, $pay_money, $type, $cache_key) {
                $lock = Cache::lock($cache_key . ":lock", 10);
                if (!$lock->get()) {
                    throw new \RuntimeException("请求过于频繁，请稍后重试");
                }

                try {
                    $yuyue = Recording::where([
                        'card_id' => $card['id'],
                        'uid' => $user->id,
                        'ymd' => Carbon::now()->format("Ymd"),
                        'type' => $type,
                        'batch_id' => 0,
                    ])->lockForUpdate()->first();
                    if ($yuyue != null) {
                        return ['error' => '您已经预约过了', 'data' => $yuyue];
                    }

                    $releaseObj = CardSell::where([
                        'id' => $cardsell_id,
                        'card_id' => $card['id'],
                        'is_sale' => 1,
                        'lock' => 0,
                    ])->where('uid', '!=', $user->id)->lockForUpdate()->first();
                    if ($releaseObj == null) {
                        return ['error' => '没有宠物可以领取'];
                    }

                    $recordingid = Recording::InsertRecording($card, [
                        'card_sell_id' => $releaseObj->id,
                        'release_uid' => $releaseObj->uid,
                        'uid' => $user->id,
                        'batch_id' => 0,
                        'price' => $releaseObj->price,
                        'deduct_credit' => $paycredit,
                        'deduct_amount' => $pay_money,
                        'type' => $type,
                    ]);

                    $remark = "用户" . $user->name . "参与预约【{$card['id']}】" . $card['name'] . "，花费" . $pay_money . $paycredit;
                    $usermoney = User::CurrencyChange($user->id, $paycredit, -$pay_money, $remark);
                    if (!$recordingid || !$usermoney) {
                        throw new \RuntimeException('预约失败');
                    }

                    return ['ok' => true];
                } finally {
                    optional($lock)->release();
                }
            });
        } catch (\RuntimeException $e) {
            Log::warning('reservation failed: ' . $e->getMessage(), ['uid' => $user->id, 'card_id' => $card['id']]);
            return $this->error($e->getMessage() ?: "预定失败");
        } catch (\Exception $e) {
            Log::error('reservation exception', ['uid' => $user->id, 'card_id' => $card['id'], 'error' => $e->getMessage()]);
            return $this->error("预定失败");
        }

        if (!empty($result['error'])) {
            return $this->error($result['error'], null, $result['data'] ?? '');
        }

        Cache::put($cache_key, $cache_value, $cache_ttl);
        return $this->success("预约成功");
    }

    /**
     * 抢购(领养)
     * @param $card
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    function snapup($card)
    {
        $paycredit = "credit2";
        $pay_money = (float) $card['adopt_price'];
        $type = 2;
        $cardsell_id = (int) \request()->input("cardsell_id");
        $carbon = Carbon::now();
        $user = $this->user->user();
        $cache_key = $carbon->format("Ymd") . "_type_" . $type . "_cardid_" . $card['id'] . "_uid_" . $user->id;
        $cache_value = $card['id'] . "-" . $user->id;
        $cache_ttl = 24 * 60;

        if (Cache::has($cache_key)) {
            return $this->error("您已经领养过了");
        }

        try {
            $result = \DB::transaction(function () use ($card, $user, $cardsell_id, $paycredit, $pay_money, $type, $cache_key, $carbon) {
                $lock = Cache::lock($cache_key . ":lock", 10);
                if (!$lock->get()) {
                    throw new \RuntimeException("请求过于频繁，请稍后重试");
                }

                try {
                    $ymd = $carbon->format('Ymd');

                    // 同一用户同卡同日只允许一个抢购记录
                    $existing = Recording::where([
                        'card_id' => $card['id'],
                        'uid' => $user->id,
                        'ymd' => $ymd,
                        'type' => $type,
                    ])->lockForUpdate()->first();
                    if ($existing != null) {
                        return ['error' => '您已经领取过了', 'data' => $existing];
                    }

                    // 已预约且已进入批次，视为已参与
                    $reservedJoined = Recording::where([
                        'card_id' => $card['id'],
                        'uid' => $user->id,
                        'ymd' => $ymd,
                        'type' => 1,
                    ])->where('batch_id', '>', 0)->lockForUpdate()->first();
                    if ($reservedJoined != null) {
                        return ['error' => '您已经领取过了', 'data' => $reservedJoined];
                    }

                    $cycle = $carbon->format("YmdH") . "-" . $card['id'];
                    $batchid = Batche::installOneId($cycle);

                    // 已预约用户：优先转入本批次
                    $yuyue = Recording::where([
                        'card_id' => $card['id'],
                        'uid' => $user->id,
                        'ymd' => $ymd,
                        'batch_id' => 0,
                        'type' => 1,
                    ])->lockForUpdate()->first();

                    if ($yuyue != null) {
                        $sellQuery = CardSell::where([
                            'card_id' => $card['id'],
                            'is_sale' => 1,
                            'lock' => 0,
                        ])->where('uid', '!=', $user->id);

                        $releaseObj = null;
                        if (!empty($yuyue->card_sell_id)) {
                            $releaseObj = (clone $sellQuery)->where('id', $yuyue->card_sell_id)->lockForUpdate()->first();
                        }
                        if ($releaseObj == null) {
                            $releaseObj = $sellQuery->orderBy('id', 'asc')->lockForUpdate()->first();
                        }
                        if ($releaseObj == null) {
                            return ['error' => '没有宠物可以领取'];
                        }

                        Recording::where('id', $yuyue->id)->update([
                            'card_sell_id' => $releaseObj->id,
                            'release_uid' => $releaseObj->uid,
                            'batch_id' => $batchid,
                        ]);
                        CardSell::where('id', $releaseObj->id)->update(['lock' => 1]);
                        if (!empty($releaseObj->recording_id)) {
                            Recording::where("id", $releaseObj->recording_id)->update(['transfer_status' => 2]);
                        }

                        return ['ok' => true, 'batchid' => $batchid, 'cardid' => $card['id']];
                    }

                    // 非预约用户：直接抢购（锁定指定卖单）
                    $releaseObj = CardSell::where([
                        'id' => $cardsell_id,
                        'card_id' => $card['id'],
                        'is_sale' => 1,
                        'lock' => 0,
                    ])->where('uid', '!=', $user->id)->lockForUpdate()->first();
                    if ($releaseObj == null) {
                        return ['error' => '没有宠物可以领取'];
                    }

                    $recording = Recording::InsertRecording($card, [
                        'card_sell_id' => $releaseObj->id,
                        'release_uid' => $releaseObj->uid,
                        'uid' => $user->id,
                        'batch_id' => $batchid,
                        'price' => $releaseObj->price,
                        'deduct_credit' => $paycredit,
                        'deduct_amount' => $pay_money,
                        'type' => $type,//抢购
                    ]);
                    if (!$recording) {
                        throw new \RuntimeException('领养失败');
                    }

                    CardSell::where("id", $releaseObj->id)->update(['lock' => 1]);
                    if (!empty($releaseObj->recording_id)) {
                        Recording::where("id", $releaseObj->recording_id)->update(['transfer_status' => 2]);
                    }

                    $remark = "用户" . $user->name . "参与领养【{$card['id']}】" . $card['name'] . "，花费" . $pay_money . $paycredit;
                    $usermoney = User::CurrencyChange($user->id, $paycredit, -$pay_money, $remark);
                    if (!$usermoney) {
                        throw new \RuntimeException('扣款失败');
                    }

                    return ['ok' => true, 'batchid' => $batchid, 'cardid' => $card['id']];
                } finally {
                    optional($lock)->release();
                }
            });
        } catch (\RuntimeException $exception) {
            Log::warning('snapup failed: ' . $exception->getMessage(), ['uid' => $user->id, 'card_id' => $card['id'] ?? 0]);
            return $this->error($exception->getMessage() ?: "领养失败");
        } catch (\Exception $exception) {
            Log::error('snapup exception', ['uid' => $user->id, 'card_id' => $card['id'] ?? 0, 'error' => $exception->getMessage()]);
            return $this->error("领养失败");
        }

        if (!empty($result['error'])) {
            return $this->error($result['error'], null, $result['data'] ?? '');
        }

        Cache::put($cache_key, $cache_value, $cache_ttl);
        Cookie::queue('batchcardid_' . $card['id'], $result['batchid']);
        return $this->success("领养成功", "", ['cardid' => $result['cardid']]);
    }

    /**
     * 抢购结果通知
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    public function snapupresult(Request $request)
    {
        $cardid = $request->input('cardid', 0);
        $batchid = $request->cookie('batchcardid_' . $cardid);
        $win = Recording::where([
            'batch_id' => $batchid,
            'card_id' => $cardid,
            'ymd' => Carbon::now()->format("Ymd"),
            'uid' => $this->user->id(),
            'winbidding' => 1,
            'userhave' => 0,
        ])->first();

        if ($win == null) {
            return $this->error("没有抽中");
        }
        $res = [
            'title' => "恭喜您抽中",
            'text' => $win->card->name,
            'src' => $this->blockService->FullImage($win->card->pic),
            'data' => 'batchcardid_' . $cardid,
        ];
        Cookie::forget('batchcardid_' . $cardid);
        return $this->success("结果获取", "", $res);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    public function announcement(Request $request)
    {
        $notice = Notice::where("is_index", 1)->first();
        return $this->success("获取数据成功", "", $notice);
    }

}
