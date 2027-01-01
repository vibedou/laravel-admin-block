<?php

namespace App\Http\Controllers\Block;



use App\Models\Config;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Validator;

class AuthController extends BaseController
{
    public function login(){

        $butBox = " <a class=\"but\" href=\"javascript:void(0)\" class=\"findpwd fw_b fs26 color_r\">扫码注册</a>";
        $href =  Config::GetKeyValue("BLOCKAPPURL","value");
        if($href){
            $butBox = " <a class=\"but\" href=\"{$href}\" class=\"findpwd fw_b fs26 color_r\">app下载</a>";
        }
        return view("auth.login",['butBox'=>$butBox]);
    }
    public function pwd(Request $request){
        if ($request->post()){
            $inputs = $request->only(['username','code','password1','password2','codekey']);

            $validator = Validator::make($inputs, [
                'username' => 'required|regex:/^1[0-9]{10}$/',
                'code' => 'required',
                'password1' => 'required|min:6',
                'password2' => 'required|same:password1',
                'codekey' => 'required',
            ],[
                'username.required'=>"手机号未填写",
                'username.regex'=>"手机号不合法",
                'code.required'=>'验证码未填写',
                'password1.required'=>'密码未填写',
                'password1.min'=>'密码至少6位',
                'password2.required'=>'确认密码未填写',
                'password2.same'=>'两次密码不一致',
                'codekey.required'=>'非法入侵',
            ]);
            $error = $validator->errors()->first();
            if ($error){
                return $this->error($error);
            }

            // 验证码缓存 key 必须与当前手机号绑定，防止用其他手机号的验证码重置密码
            $expectedKey = "sendcode_" . $inputs['username'];
            if (!hash_equals($expectedKey, (string) $inputs['codekey'])) {
                return $this->error("非法入侵");
            }

            $cachecode = Cache::get($expectedKey);
            if($cachecode == null){
                return $this->error("验证码已过期");
            }
            if(!hash_equals((string) $cachecode, (string) $inputs['code'])){
                return $this->error("验证码填写有误");
            }

            $info = User::where("phone",$inputs['username'])->first();

            if($info == null){
                return $this->error("该用户不存在，请进行注册");
            }

            User::where("id",$info->id)->update([
                'password'=>PwdEncrypt($inputs['password1'])
            ]);
            // 验证码一次性使用
            Cache::forget($expectedKey);
            return $this->success("修改成功",route("block.Auth.login"));
        }
        return view("auth.pwd");
    }

    public function register($rcode=0){
        if ($rcode){
            Cookie::queue("register_uid",$rcode);
        }
        return view("auth.register",['rcode'=>$rcode]);
    }

    public function doregister(Request $request){
        $inputs = $request->only(['username', 'rcode','password']);
        $validator = Validator::make($inputs, [
            'username' => 'required|regex:/^1[0-9]{10}$/',
            'password' => 'required|min:6',
            'rcode' => 'required',
        ], [
            'username.required' => '手机号未填写',
            'username.regex' => '手机号填写有误',
            'password.required' => '密码未填写',
            'password.min' => '密码至少6位',
            'rcode.required' => '请进行扫码注册',
        ]);
        if ($validator->fails()) {
            return $this->error($validator->errors()->first());
        }

        $user = User::where("phone",$inputs['username'])->first();
        if($user){
            return $this->error("该用户已经注册");
        }
        $parent_ids =\Vinkla\Hashids\Facades\Hashids::decode($inputs['rcode']);
        if(empty($parent_ids)){
            return $this->error("请进行扫码注册");
        }

        $parent_id =$parent_ids[0] ;
        $parent_user = User::where("id",$parent_id)->first();
        if($parent_user == null){
            return $this->error("请进行扫码注册");
        }
        //存储数据
        $create = User::create([
            'name'=>$inputs['username'],
            'phone'=>$inputs['username'],
            'password'=>PwdEncrypt($inputs['password']),
            'parent_id'=>$parent_id,
            'email'=>rand()."@zqw.xyz",
            'status'=>0
        ]);

        return $this->success("注册成功",route("block.Auth.login"),['id'=>$create->id]);

    }

    //
    public function dologin(Request $request){
        $inputs = $request->all();
        $validator = Validator::make($inputs, [
            'username' => 'required',
            'password' => 'required'
        ], [
            'required' => '未填写',
        ]);
        if ($validator->fails()) {
            return $this->error($validator->errors()->first());
        }
        $username = $inputs['username'];
        $password = $inputs['password'];
        $remember = !empty($inputs['remember']);

        $userinfo = User::where("phone", $username)->first();
        if ($userinfo == null || !PwdVerify($password, $userinfo->password)) {
            return $this->error("用户名或密码错误");
        }
        // 兼容旧 md5 密码，登录成功后升级为哈希
        if (preg_match('/^[a-f0-9]{32}$/i', (string) $userinfo->password)) {
            $userinfo->password = PwdEncrypt($password);
            $userinfo->save();
        }

        $statusmsg = [
            -1 => '待激活',
            0 => '正常',
            1 => '账号冻结'
        ];

        if((int) $userinfo->status !== 0){
            $msg = $statusmsg[$userinfo->status] ?? '账号状态异常';
            return $this->error($msg);
        }
        User::modelGurd()->login($userinfo,$remember);
        $uid=User::modelGurd()->id();
        return $this->success("登录成功",route("block.home.index"),$uid);
    }
}
