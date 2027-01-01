<?php

use Encore\Admin\Auth\Database\Administrator;
use Encore\Admin\Auth\Database\Menu;
use Encore\Admin\Auth\Database\Permission;
use Encore\Admin\Auth\Database\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminMenuSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // 基础权限（兼容未执行 admin:install 初始化数据的场景）
        $this->ensureBasePermissions();
        $this->ensureRoles();
        $this->ensureAdministrator();

        // 先确保 laravel-admin 自带管理菜单存在
        $adminParent = $this->ensureMenu(null, '系统管理', 'fa-tasks', '', 20);
        $this->ensureMenu($adminParent->id, '管理员', 'fa-users', 'auth/users', 21);
        $this->ensureMenu($adminParent->id, '角色', 'fa-user', 'auth/roles', 22);
        $this->ensureMenu($adminParent->id, '权限', 'fa-ban', 'auth/permissions', 23);
        $this->ensureMenu($adminParent->id, '菜单', 'fa-bars', 'auth/menu', 24);
        $this->ensureMenu($adminParent->id, '操作日志', 'fa-history', 'auth/logs', 25);

        // 业务菜单
        $this->ensureMenu(null, '首页', 'fa-bar-chart', '/', 1);
        $this->ensureMenu(null, '会员管理', 'fa-users', 'user', 2);
        $this->ensureMenu(null, '会员关系树', 'fa-sitemap', 'usertree', 3);
        $this->ensureMenu(null, '实名认证', 'fa-id-card', 'identity', 4);
        $this->ensureMenu(null, '资金日志', 'fa-list-alt', 'creditlog', 5);
        $this->ensureMenu(null, '资金审核', 'fa-check-square-o', 'creditreview', 6);
        $this->ensureMenu(null, '系统配置', 'fa-cogs', 'config', 7);

        $blockParent = $this->ensureMenu(null, '区块管理', 'fa-cubes', '', 10);
        $this->ensureMenu($blockParent->id, '卡片图鉴', 'fa-image', 'block/card', 11);
        $this->ensureMenu($blockParent->id, '批次管理', 'fa-clock-o', 'block/batche', 12);
        $this->ensureMenu($blockParent->id, '公告管理', 'fa-bullhorn', 'block/notice', 13);
        $this->ensureMenu($blockParent->id, '领养记录', 'fa-paw', 'block/recording', 14);
        $this->ensureMenu($blockParent->id, '出售记录', 'fa-exchange', 'block/sell', 15);
        $this->ensureMenu($blockParent->id, '申诉管理', 'fa-gavel', 'block/appeal', 16);
        $this->ensureMenu($blockParent->id, '区块配置', 'fa-gear', 'block/config', 17);
    }

    protected function ensureMenu($parentId, $title, $icon, $uri, $order)
    {
        $query = Menu::query()->where('title', $title);
        if ($parentId === null) {
            $query->where(function ($q) {
                $q->whereNull('parent_id')->orWhere('parent_id', 0);
            });
        } else {
            $query->where('parent_id', $parentId);
        }

        $menu = $query->first();
        if (!$menu) {
            $menu = new Menu();
            $menu->title = $title;
        }

        $menu->parent_id = $parentId ?: 0;
        $menu->icon = $icon;
        $menu->uri = $uri;
        $menu->order = $order;
        $menu->save();

        return $menu;
    }

    protected function ensureBasePermissions()
    {
        $permissions = [
            ['name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*'],
            ['name' => 'Dashboard', 'slug' => 'dashboard', 'http_method' => 'GET', 'http_path' => '/'],
            ['name' => 'Login', 'slug' => 'auth.login', 'http_method' => '', 'http_path' => "/auth/login\r\n/auth/logout"],
            ['name' => 'User setting', 'slug' => 'auth.setting', 'http_method' => 'GET,PUT', 'http_path' => '/auth/setting'],
            ['name' => 'Auth management', 'slug' => 'auth.management', 'http_method' => '', 'http_path' => "/auth/roles\r\n/auth/permissions\r\n/auth/menu\r\n/auth/logs"],
        ];

        foreach ($permissions as $item) {
            $permission = Permission::query()->where('slug', $item['slug'])->first();
            if (!$permission) {
                $permission = new Permission();
                $permission->slug = $item['slug'];
            }
            $permission->name = $item['name'];
            $permission->http_method = $item['http_method'];
            $permission->http_path = $item['http_path'];
            $permission->save();
        }
    }

    protected function ensureRoles()
    {
        $administrator = Role::query()->where('slug', 'administrator')->first();
        if (!$administrator) {
            $administrator = new Role();
            $administrator->slug = 'administrator';
        }
        $administrator->name = 'Administrator';
        $administrator->save();

        // 管理员角色默认拥有全部权限
        $allPermission = Permission::query()->where('slug', '*')->first();
        if ($allPermission) {
            $administrator->permissions()->syncWithoutDetaching([$allPermission->id]);
        }
    }

    protected function ensureAdministrator()
    {
        $admin = Administrator::query()->where('username', 'admin')->first();
        if (!$admin) {
            $admin = new Administrator();
            $admin->username = 'admin';
            $admin->name = 'Administrator';
            $admin->password = Hash::make('admin');
        }

        if (!$admin->name) {
            $admin->name = 'Administrator';
        }
        if (!$admin->password) {
            $admin->password = Hash::make('admin');
        }
        $admin->save();

        $role = Role::query()->where('slug', 'administrator')->first();
        if ($role) {
            $admin->roles()->syncWithoutDetaching([$role->id]);
        }

        $allPermission = Permission::query()->where('slug', '*')->first();
        if ($allPermission) {
            $admin->permissions()->syncWithoutDetaching([$allPermission->id]);
        }
    }
}
