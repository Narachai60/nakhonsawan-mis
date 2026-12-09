<?php

namespace App\Console\Commands;

use App\Models\WorkspaceUser;
use App\Services\WorkspaceDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class WorkspaceAccessCommand extends Command
{
    protected $signature = 'workspace:access {username : New or existing MIS username} {--reset : Reset only this exact existing username} {--email= : Optional email for a new account} {--module=le}';
    protected $description = 'Create a MIS workspace login or explicitly reset its password; display a generated password once';

    public function handle()
    {
        $username = trim((string) $this->argument('username'));
        $module = (string) $this->option('module');
        $reset = (bool) $this->option('reset');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,79}$/D', $username) || !array_key_exists($module, config('workspace.modules', []))) {
            $this->error('ชื่อผู้ใช้ต้องมี 3–80 ตัวอักษร ใช้ภาษาอังกฤษ ตัวเลข จุด ขีด หรือขีดล่าง และระบุหมวดงานที่มีอยู่');
            return 1;
        }
        $email = $this->option('email');
        if ($reset && $email !== null) {
            $this->error('รีเซ็ตรหัสผ่านไม่เปลี่ยนอีเมล กรุณาไม่ใช้ --email ร่วมกับ --reset');
            return 1;
        }
        if ($email !== null && (!is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $this->error('อีเมลไม่ถูกต้อง');
            return 1;
        }
        // A local-only identity, not a deliverable email address; login uses username.
        $email = $email ?? 'mis-'.substr(hash('sha256', strtolower($username)), 0, 24).'@workspace.invalid';
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@+-_';
        $password = '';
        for ($i = 0; $i < 24; $i++) $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $columns = Schema::connection(WorkspaceDatabase::name())->getColumnListing('users');
        try {
            $created = WorkspaceDatabase::connection()->transaction(function () use ($username, $module, $reset, $email, $password, $columns) {
                $user = WorkspaceUser::where('username', $username)->lockForUpdate()->first();
                if ($reset && !$user) throw new \DomainException('ไม่พบชื่อผู้ใช้นี้ จึงไม่ได้เปลี่ยนข้อมูลใด');
                if (!$reset && $user) throw new \DomainException('ชื่อผู้ใช้นี้มีอยู่แล้ว กรุณาใช้ชื่อใหม่ หรือเพิ่ม --reset หากต้องการรีเซ็ตบัญชีนี้โดยตรง');
                $created = !$user;
                if ($created) {
                    if (WorkspaceUser::where('email', $email)->exists()) throw new \DomainException('อีเมลนี้ถูกใช้แล้ว จึงไม่ได้สร้างบัญชีซ้ำ');
                    $user = new WorkspaceUser;
                    $attributes = ['email' => $email, 'username' => $username, 'firstname' => $username, 'lastname' => '', 'name' => $username, 'is_admin' => 0, 'role' => 2];
                    $user->forceFill(array_intersect_key($attributes, array_flip($columns)));
                }
                $user->password = Hash::make($password);
                if (in_array('remember_token', $columns, true)) $user->remember_token = bin2hex(random_bytes(30));
                $user->save();
                $permissions = WorkspaceDatabase::connection()->table('workspace_user_permissions');
                if (!$permissions->where('user_id', $user->id)->where('module', $module)->exists()) {
                    WorkspaceDatabase::connection()->table('workspace_user_permissions')->insert(['user_id' => $user->id, 'module' => $module, 'created_at' => now(), 'updated_at' => now()]);
                }
                return $created;
            });
        } catch (\DomainException $e) {
            $this->error($e->getMessage()); return 1;
        }
        // Only emit after the transaction commits. No plaintext password is stored in files or database.
        $this->info($created ? 'สร้างบัญชี MIS และให้สิทธิ์หมวดงานแล้ว' : 'เปลี่ยนรหัสผ่านบัญชี MIS แล้ว');
        $this->line('Username: '.$username);
        $this->line('Password: '.$password);
        $this->line('เข้าใช้งานที่ /login — กรุณาเก็บรหัสผ่านที่แสดงครั้งนี้ไว้');
        return 0;
    }
}
