<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class WorkspaceDatabase
{
    public static function name(): string
    {
        $name = config('workspace.connection', 'mysql');
        if (in_array($name, ['pgsql', 'mysql_hos', 'mysql2'], true) || !in_array(config('database.connections.'.$name.'.driver'), ['mysql', 'sqlite'], true)) {
            throw new \RuntimeException('พื้นที่ทำงานต้องใช้ฐาน MIS แยกจาก HOSxP');
        }
        return $name;
    }

    public static function connection()
    {
        return DB::connection(self::name());
    }
}
