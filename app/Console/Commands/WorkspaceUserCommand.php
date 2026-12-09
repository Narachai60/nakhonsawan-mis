<?php

namespace App\Console\Commands;

use App\Models\WorkspaceUser;
use App\Services\WorkspaceDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class WorkspaceUserCommand extends Command
{
    protected $signature = 'workspace:user {email : Email of an existing or new MIS account} {--module=le} {--revoke : Remove this module permission}';
    protected $description = 'Create a MIS workspace account or grant/revoke a module permission; never writes HOSxP';

    public function handle()
    {
        $email = (string) $this->argument('email'); $module = (string) $this->option('module');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !array_key_exists($module, config('workspace.modules'))) {
            $this->error('อีเมลหรือหมวดงานไม่ถูกต้อง'); return 1;
        }
        $user = WorkspaceUser::where('email', $email)->first();
        if ($this->option('revoke')) {
            if ($user) WorkspaceDatabase::connection()->table('workspace_user_permissions')->where('user_id', $user->id)->where('module', $module)->delete();
            $this->info('ยกเลิกสิทธิ์หมวดงานแล้ว'); return 0;
        }
        if (!$user) {
            $username = $this->ask('ชื่อผู้ใช้ (ภาษาอังกฤษหรือตัวเลข)');
            if (!is_string($username) || !preg_match('/^[a-zA-Z0-9._-]{3,80}$/D', $username) || WorkspaceUser::where('username', $username)->exists()) {
                $this->error('ชื่อผู้ใช้ไม่ถูกต้องหรือถูกใช้แล้ว'); return 1;
            }
            $firstname = $this->ask('ชื่อที่ใช้แสดง');
            $password = $this->secret('รหัสผ่านอย่างน้อย 12 ตัวอักษร');
            if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || $password !== $this->secret('ยืนยันรหัสผ่าน')) {
                $this->error('รหัสผ่านไม่ตรงกันหรือความยาวไม่อยู่ในช่วง 12–72 ตัวอักษร'); return 1;
            }
            if (!is_string($firstname) || mb_strlen($firstname) > 100 || trim($firstname) === '') { $this->error('กรุณาระบุชื่อ'); return 1; }
            $attributes = ['email' => $email, 'username' => $username, 'password' => Hash::make($password), 'firstname' => $firstname, 'lastname' => '', 'name' => $firstname, 'is_admin' => 0, 'role' => 2];
            $columns = Schema::connection(WorkspaceDatabase::name())->getColumnListing('users');
            $user = new WorkspaceUser; $user->forceFill(array_intersect_key($attributes, array_flip($columns))); $user->save();
        }
        WorkspaceDatabase::connection()->table('workspace_user_permissions')->updateOrInsert(
            ['user_id' => $user->id, 'module' => $module], ['created_at' => now(), 'updated_at' => now()]
        );
        $this->info('บัญชีพร้อมเข้าใช้งานหมวด '.$module.' ที่ /login'); return 0;
    }
}
