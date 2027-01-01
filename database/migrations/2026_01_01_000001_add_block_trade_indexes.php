<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBlockTradeIndexes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('block_recordings', function (Blueprint $table) {
            $table->index(['uid', 'card_id', 'ymd', 'type'], 'idx_block_recordings_user_card_day_type');
            $table->index(['card_id', 'ymd', 'type', 'winbidding'], 'idx_block_recordings_card_day_type_win');
            $table->index(['batch_id', 'card_id'], 'idx_block_recordings_batch_card');
            $table->index(['card_sell_id'], 'idx_block_recordings_cardsell');
        });

        Schema::table('block_card_sells', function (Blueprint $table) {
            $table->index(['card_id', 'is_sale', 'lock'], 'idx_block_card_sells_card_sale_lock');
            $table->index(['uid', 'recording_id'], 'idx_block_card_sells_uid_recording');
        });

        Schema::table('block_recording_pay_reviews', function (Blueprint $table) {
            $table->index(['recording_id', 'status'], 'idx_block_pay_reviews_recording_status');
            $table->index(['from_uid', 'uid'], 'idx_block_pay_reviews_from_uid');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('block_recordings', function (Blueprint $table) {
            $table->dropIndex('idx_block_recordings_user_card_day_type');
            $table->dropIndex('idx_block_recordings_card_day_type_win');
            $table->dropIndex('idx_block_recordings_batch_card');
            $table->dropIndex('idx_block_recordings_cardsell');
        });

        Schema::table('block_card_sells', function (Blueprint $table) {
            $table->dropIndex('idx_block_card_sells_card_sale_lock');
            $table->dropIndex('idx_block_card_sells_uid_recording');
        });

        Schema::table('block_recording_pay_reviews', function (Blueprint $table) {
            $table->dropIndex('idx_block_pay_reviews_recording_status');
            $table->dropIndex('idx_block_pay_reviews_from_uid');
        });
    }
}
