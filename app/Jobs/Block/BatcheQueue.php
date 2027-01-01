<?php

namespace App\Jobs\Block;


use App\Models\Block\Batche;
use App\Models\Block\Recording;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BatcheQueue implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $cycle;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($cycle)
    {
        $this->cycle = $cycle;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $cycle = $this->cycle;
        try {
            DB::transaction(function () use ($cycle) {
                // 行锁 + 状态校验，避免同一批次被并发重复中奖/重复退款
                $b = Batche::where("cycle", $cycle)->lockForUpdate()->first();
                if ($b == null || (int) $b->queue === 1 || (int) $b->status === 2) {
                    return;
                }
                // 认领批次：并发的另一个处理器看到 queue=1 会直接返回
                $b->queue = 1;
                $b->save();

                $partner = Recording::where("batch_id", $b->id)->orderBy("created_at")->get();
                if ($partner->isEmpty()) {
                    $b->status = 2;
                    $b->save();
                    return;
                }
                $partners = $partner->toArray();

                $failure = [];
                $bonanza = [];
                $temp_release_uid = [];
                foreach ($partners as $k => $v) {
                    if (in_array($v['release_uid'], $temp_release_uid)) {
                        $failure[$k] = $v;
                    } else {
                        $bonanza[$k] = $v;
                        $temp_release_uid[] = $v['release_uid'];
                    }
                }
                Log::info($cycle . "队列执行获胜数组：" . json_encode($temp_release_uid));

                // 获胜者处理函数
                $this->winfun($bonanza);
                // 失败者处理
                $this->failfun($failure);
                // 队列执行完毕（2=执行结束，1=执行结束）
                $b->status = 2;
                $b->queue = 1;
                $b->save();
            });
        } catch (\Exception $e) {
            // 执行失败时释放认领标记，允许下一轮队列重新处理
            Batche::where('cycle', $cycle)->where('status', '<', 2)->update(['queue' => 0]);
            Log::error("{$cycle}队列执行失败" . $e->getMessage());
        }
    }

    private function winfun($wins)
    {
        foreach ($wins as $win) {
            //记录表 状态改为中标
            Recording::where("id", $win['id'])->update([
                'winbidding' => 1,
                'winbidding_at' => Carbon::now()
            ]);
            $this->sendsms($win);
        }
    }

    private function sendsms(&$win)
    {
        //发布人
        $release_uid = $win['release_uid'];
        $r = User::where("id", $release_uid)->first(['phone']);
        $rphone = $r ? $r->phone : '';

        //领取人
        $uid = $win['uid'];
        $u = User::where("id", $uid)->first(['phone']);
        $uphone = $u ? $u->phone : '';

        Log::info("抢购通知", [
            'cycle' => $this->cycle,
            'release_phone' => $rphone,
            'adopt_phone' => $uphone,
        ]);
    }

    //归还失败者的扣除
    private function failfun($fail)
    {
        foreach ($fail as $v) {
            if ($v['uid'] && $v['deduct_credit'] && $v['deduct_amount']) {
                $updated = Recording::where('id', $v['id'])
                    ->where('refund', 0)
                    ->update(['refund' => 1]);
                if (!$updated) {
                    continue;
                }
                $remark = "没有中标" . $v['card_id'] . "归还" . $v['deduct_amount'];
                \App\Models\User::CurrencyChange($v['uid'], $v['deduct_credit'], $v['deduct_amount'], $remark);
            }
        }
    }
}
