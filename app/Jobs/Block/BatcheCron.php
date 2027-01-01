<?php

namespace App\Jobs\Block;

use App\Models\Block\Batche;
use App\Models\Timing;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BatcheCron implements ShouldQueue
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
        $candidates = Batche::where('queue', 0)
            ->whereIn('status', [0, 1])
            ->get(['id', 'cycle']);

        if ($candidates->isEmpty()) {
            return;
        }

        // 原子认领批次：每分钟调度一次，避免同一批次被重复投递/并发处理
        foreach ($candidates as $batch) {
            $claimed = Batche::where('id', $batch->id)
                ->where('queue', 0)
                ->whereIn('status', [0, 1])
                ->update(['queue' => 1]);

            if ($claimed) {
                try {
                    dispatch(new BatcheQueue($batch->cycle));
                } catch (\Throwable $e) {
                    Batche::where('id', $batch->id)->where('queue', 1)->update(['queue' => 0]);
                    throw $e;
                }
            }
        }

        Timing::RunsetInc("count", 1, [
            'jobname' => "BatcheCron",
            'ymd' => Carbon::now()->format("Ymd"),
            'dec' => "抢购队列每分钟执行一次",
            'count' => 1,
        ]);
    }
}
