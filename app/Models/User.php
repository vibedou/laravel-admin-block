<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class User extends AuthUser implements Authenticatable
{
    //
    use Notifiable, SoftDeletes;


    /**
     * @var array
     */
    protected $fillable = [
        'parent_id',
        'name',
        'phone',
        'email',
        'password',
        'avatar',
        'realname',
        'idcard',
        'credit1',
        'credit2',
        'credit3',
        'credit4',
        'credit5',
        'credit6',
        'status',
        'order',
        'level',
        'path'
    ];

    /**
     *
     */
    protected static function boot()
    {
        parent::boot();
        //用于初始化 path 和 level 字段值
        static::creating(function (User $user) {
            // 如果创建的是一个根类目
            if (empty($user->parent_id)) {
                // 将层级设为 0
                $user->level = 0;
                // 将 path 设为 -
                $user->path  = '';
            } else {
                // 将层级设为父类目的层级 + 1
                $user->level = $user->parent->level + 1;
                // 将 path 值设为父类目的 path 追加父类目 ID 以及最后跟上一个 - 分隔符
                $user->path  = $user->parent->path.$user->parent_id.',';
            }
        });
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function parent()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return mixed
     */
    public static function modelGurd()
    {
        return Auth::guard("wapblock");
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function sons()
    {
        return $this->hasMany($this, 'parent_id', 'id')->select([
            'id', 'parent_id', 'name', 'phone', 'email','created_at'
        ]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function verifie()
    {
        return $this->belongsTo(IdentityReview::class, 'uid');
    }



    public static function Transfer($form_uid, $touid, $currency, $much, $remark = [])
    {
        $credits = array_keys(CreditChinese());
        if (!in_array($currency, $credits, true)) {
            throw new \InvalidArgumentException("无法对" . $currency . "操作");
        }
        $amount = abs((float) $much);
        if ($amount <= 0) {
            throw new \InvalidArgumentException("转账金额必须大于0");
        }
        if ((int) $form_uid === (int) $touid) {
            throw new \InvalidArgumentException("不能给自己转账");
        }

        return DB::transaction(function () use ($form_uid, $touid, $currency, $amount, $remark) {
            //提交一个转账申请 默认是自动审核通过
            $review = CreditReview::create([
                'type' => 3,
                'p_uid' => $form_uid,
                'uid' => $touid,
                'credit' => $currency,
                'number' => $amount,
                'status' => 1,
            ]);

            $f_remark = $remark['f'] ?? "主动转账给" . $touid . $amount;
            $f = self::applyCurrencyChange($form_uid, $currency, -$amount, $f_remark);
            $t_remark = $remark['t'] ?? "接收{$form_uid}转账" . $amount;
            $t = self::applyCurrencyChange($touid, $currency, $amount, $t_remark);

            return $review && $f && $t;
        });
    }


    public static function CurrencyChange($uid, $credit = "credit1", $much = 0.00, $remark = "")
    {
        $credits = array_keys(CreditChinese());
        if (!in_array($credit, $credits, true)) {
            throw new \InvalidArgumentException("无法对" . $credit . "操作");
        }
        $much = (float) $much;
        if (abs($much) < 0.0000001) {
            throw new \InvalidArgumentException("变动金额不能为0");
        }

        $callback = function () use ($uid, $credit, $much, $remark) {
            return self::applyCurrencyChange($uid, $credit, $much, $remark);
        };

        // 兼容外层已开启事务的场景，避免嵌套事务导致提交/回滚边界混乱
        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        return DB::transaction($callback);
    }

    /**
     * 在事务内对用户余额做原子变更并记录日志。
     */
    protected static function applyCurrencyChange($uid, $credit, $much, $remark = "")
    {
        $user = self::where('id', $uid)->lockForUpdate()->first();
        if (!$user) {
            throw new \RuntimeException("用户不存在");
        }

        $opt = $much > 0 ? '+' : '-';
        $amount = abs((float) $much);
        if ($much < 0) {
            if ((float) $user->{$credit} < $amount) {
                throw new \RuntimeException("余额不足");
            }
            $user->{$credit} = (float) $user->{$credit} - $amount;
            if ($remark === '') {
                $remark = "减少" . $amount;
            }
        } else {
            $user->{$credit} = (float) $user->{$credit} + $amount;
            if ($remark === '') {
                $remark = "增加" . $amount;
            }
        }
        $user->save();

        $log = CreditLog::create([
            'option' => $opt,
            'credit' => $credit,
            'uid' => $uid,
            'much' => $much,
            'remark' => $remark,
        ]);

        return $log && $user;
    }
}
