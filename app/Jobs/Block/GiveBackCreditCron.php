<?php

namespace App\Jobs\Block;

use App\Models\Block\Recording;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GiveBackCreditCron implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $yuyue = Recording::where([
            'batch_id' => 0,
            'type' => 1,
            'winbidding' => 0,
            'userhave' => 0,
            'refund' => 0,
        ])->get();

        foreach ($yuyue as $recording) {
            $this->GiveBackCreditOne($recording);
        }
    }

    private function GiveBackCreditOne($recording)
    {
        if (!$recording->deduct_credit || !$recording->deduct_amount) {
            return;
        }

        try {
            DB::transaction(function () use ($recording) {
                // 原子标记退款，避免并发任务重复返还积分
                $updated = Recording::where('id', $recording->id)
                    ->where('refund', 0)
                    ->update(['refund' => 1]);
                if (!$updated) {
                    return;
                }

                $remark = '预约没有参与抢购退还积分';
                \App\Models\User::CurrencyChange(
                    $recording->uid,
                    $recording->deduct_credit,
                    $recording->deduct_amount,
                    $remark
                );
            });
        } catch (\Exception $e) {
            Log::error('预约退还积分失败', [
                'recording_id' => $recording->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
