<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GrantRuntimeAccess extends Command
{
    protected $signature = 'db:grant-runtime
        {role? : Role PostgreSQL mà app dùng khi chạy (mặc định là DB_USERNAME)}
        {--database=pgsql_owner : Kết nối của role chủ bảng}';

    protected $description = 'Cấp cho role của app quyền đọc/ghi dữ liệu, trừ sửa/xóa nhật ký duyệt (chạy lại sau mỗi lần migrate)';

    /** Bảng chỉ được thêm dòng: role của app không được UPDATE/DELETE/TRUNCATE kể cả khi app bị chiếm quyền. */
    public const APPEND_ONLY = ['proposal_approvals'];

    /** Bảng chỉ role chủ bảng ghi. */
    public const READ_ONLY = ['migrations'];

    public function handle(): int
    {
        $role = $this->argument('role') ?? config('database.connections.pgsql.username');

        if (! is_string($role) || ! preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role)) {
            $this->error('Tên role không hợp lệ (chỉ chữ thường, số, gạch dưới).');

            return self::FAILURE;
        }

        $connection = DB::connection($this->option('database'));

        if ($role === $connection->selectOne('select current_user as name')->name) {
            $this->error("Role {$role} đang là role chủ bảng: app phải dùng một role khác thì việc tách quyền mới có tác dụng.");

            return self::FAILURE;
        }

        $connection->transaction(function () use ($connection, $role) {
            foreach (self::statements($role) as $sql) {
                $connection->statement($sql);
            }
        });

        $this->info("Đã cấp quyền cho role {$role}: đọc/ghi dữ liệu, nhật ký duyệt chỉ thêm.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    public static function statements(string $role): array
    {
        $role = '"'.$role.'"';
        $statements = [
            "grant usage on schema public to {$role}",
            "grant select, insert, update, delete on all tables in schema public to {$role}",
            "revoke truncate, references, trigger on all tables in schema public from {$role}",
            "grant usage, select on all sequences in schema public to {$role}",
        ];

        foreach (self::APPEND_ONLY as $table) {
            $statements[] = "revoke update, delete on {$table} from {$role}";
        }

        foreach (self::READ_ONLY as $table) {
            $statements[] = "revoke insert, update, delete on {$table} from {$role}";
        }

        return $statements;
    }
}
