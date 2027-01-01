<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class SmsController extends Controller
{
    //
    public function sendcode(Request $request)
    {
        $inputs = $request->only("phone");
        $validator = Validator::make($inputs, [
            'phone' => 'required|regex:/^1[0-9]{10}$/',
        ],[
            'phone.required'=>"手机号未填写",
            'phone.regex'=>"手机号不合法"
        ]);
        $error = $validator->errors()->first();
        if ($error){
            return ApiResult(0,$error);
        }

        // 同一手机号 60 秒内只允许发送一次，避免短信轰炸
        $limitKey = "sendcode_limit_" . $inputs['phone'];
        if (!Cache::add($limitKey, 1, 60)) {
            return ApiResult(0, "发送过于频繁，请稍后再试");
        }

        // 同一 IP 每小时限制发送次数
        $ipLimitKey = "sendcode_ip_" . md5((string) $request->ip()) . "_" . date('YmdH');
        $ipCount = (int) Cache::get($ipLimitKey, 0);
        if ($ipCount >= 20) {
            return ApiResult(0, "发送过于频繁，请稍后再试");
        }
        Cache::put($ipLimitKey, $ipCount + 1, 3600);

        $code = str_pad((string) random_int(1, 999999), 6, "0", STR_PAD_LEFT);
        $cache_key = "sendcode_" . $inputs['phone'];
        $res = SendPhoneCode($inputs['phone'], $code);
        if (!$res) {
            // 发送失败时释放手机号限流，允许用户重试
            Cache::forget($limitKey);
            return ApiResult(0, "发送失败");
        }
        $ttl = 60;
        Cache::put($cache_key, $code, $ttl);
        return ApiResult(1, "发送成功有效期1分钟", ['codekey'=>$cache_key,'ttl'=>$ttl]);
    }
}
