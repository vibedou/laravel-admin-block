<?php

namespace App\Http\Controllers\Block;


use App\Models\Block\LotteryLog;
use App\Models\User;
use App\Models\UserSign;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GameController extends BaseController
{
    /**
     * @var array
     */
    private $prize = [
        ['id' => 1, 'name' => "iPhone 11 Pro Max", 'images' => "/block/images/choujiang/case/apple.jpg",],
        ['id' => 2, 'name' => "60积分", 'images' => "/block/images/choujiang/case/money.jpg",],
        ['id' => 3, 'name' => "5888现金红包", 'images' => "/block/images/choujiang/case/hongbao.png",],
        ['id' => 4, 'name' => "100积分", 'images' => "/block/images/choujiang/case/apple.jpg",],
        ['id' => 5, 'name' => "888现金红包", 'images' => "/block/images/choujiang/case/hongbao.png",],
        ['id' => 6, 'name' => "60积分", 'images' => "/block/images/choujiang/case/money.jpg",],
        ['id' => 7, 'name' => "3888现金红包", 'images' => "/block/images/choujiang/case/hongbao.png",],
        ['id' => 8, 'name' => "谢谢参与", 'images' => "/block/images/choujiang/case/think.png",]
    ];
    /**
     * @var int
     */
    private $needmoney = 388;

    //

    /**
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function lottery()
    {

        //付出积分
        $paycurrency = "credit2";
        $user = $this->user->user();

        $list = $this->prize;
        $ids = array_column($list, "id");
        $data = [
            'uid' => $user->id,
            'needdoge' => $this->needmoney,
            'havedoge' => CreditNumberFormat($user->$paycurrency),
            'cha' => $user->$paycurrency . "-" . $this->needmoney,
            'ids' => implode(",", $ids)
        ];
        $map = array(
            'uid' => $user->id,
        );
        $log = LotteryLog::where($map)->get()->toArray();

        return view("game.lottery", [
            'list' => $list,
            'data' => $data,
            'reslist' => $log
        ]);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Exception
     */
    public function lotterypost(Request $request)
    {
        $paycurrency = "credit2";
        $identity = $this->identity();
        $lottery_id = 8;
        if (!$identity) {
            return $this->error("还没实名认证审核");
        }
        $user = $this->user->user();

        $lock = Cache::lock("lottery_user_" . $user->id, 10);
        if (!$lock->get()) {
            return $this->error("请求过于频繁，请稍后重试");
        }

        try {
            $ok = DB::transaction(function () use ($user, $paycurrency, $lottery_id) {
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();
                if (!$lockedUser || (float) $lockedUser->$paycurrency < $this->needmoney) {
                    return false;
                }

                $info = $this->prize[$lottery_id - 1];
                $remark = "用户" . $user->name . "参与抽奖，花费" . $this->needmoney . $paycurrency;
                $usermoney = User::CurrencyChange($user->id, $paycurrency, -($this->needmoney), $remark);
                $log = LotteryLog::insert([
                    'uid' => $user->id,
                    'phone' => $user->phone,
                    'prizename' => $info['name'],
                    'deduct_credit' => $paycurrency,
                    'deduct_amount' => $this->needmoney,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);

                return $log && $usermoney;
            });
        } finally {
            optional($lock)->release();
        }

        if (!$ok) {
            return $this->error("成就点余额不足或参与失败，请重试!");
        }
        return $this->success("抽奖成功", "", $this->prize[$lottery_id - 1]);
    }

    public function sign(Request $request)
    {
        $user = $this->user->user();
        $ymd = Carbon::now()->format("Ymd");
        $lock = Cache::lock("sign_user_" . $user->id . "_" . $ymd, 10);
        if (!$lock->get()) {
            return $this->error("请求过于频繁，请稍后重试");
        }

        try {
            $created = DB::transaction(function () use ($user) {
                $count = UserSign::where([
                    'uid' => $user->id,
                    'ymd' => Carbon::now()->format("Ymd")
                ])->count();
                if ($count > 0) {
                    return false;
                }
                UserSign::create([
                    'uid' => $user->id,
                    'source' => 0,//自己签到
                    'status' => 0,
                ]);
                return true;
            });
        } finally {
            optional($lock)->release();
        }

        if (!$created) {
            return $this->error("您已经签到过了");
        }
        return $this->success("签到成功");
    }
}
