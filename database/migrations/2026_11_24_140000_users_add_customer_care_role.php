<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GH-05: add CUSTOMER_CARE to users.role ENUM (TEST-approved).
 * MySQL: ALTER ENUM. SQLite: rebuild CHECK when CUSTOMER_CARE is missing
 * (fresh installs also include it in create_users).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('MANAGER','TEAM_LEADER','EMPLOYEE','ACCOUNTANT','ASSISTANT','DRIVER','SALES','CUSTOMER_CARE') NOT NULL DEFAULT 'EMPLOYEE'");

            return;
        }

        if ($driver !== 'sqlite') {
            return;
        }

        $sql = (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name='users'")->sql ?? '');
        if ($sql === '' || str_contains($sql, "'CUSTOMER_CARE'")) {
            return;
        }

        Schema::disableForeignKeyConstraints();

        Schema::create('users_customer_care_role_tmp', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->string('job_title_ar', 150)->nullable();
            $table->string('job_title_en', 150)->nullable();
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->enum('role', ['MANAGER', 'TEAM_LEADER', 'EMPLOYEE', 'ACCOUNTANT', 'ASSISTANT', 'DRIVER', 'SALES', 'CUSTOMER_CARE'])
                ->default('EMPLOYEE')
                ->index();
            $table->boolean('can_confirm_gross_loss')->default(false);
            $table->enum('currency', ['EGP', 'AED']);
            $table->enum('language_preference', ['ar', 'en'])->default('ar');
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->enum('shift_type_default', ['FULL_TIME', 'ONLINE_HALF', 'ONLINE_FULL'])->default('FULL_TIME');
            $table->json('shift_types_default')->nullable();
            $table->time('work_start_time')->nullable();
            $table->time('work_end_time')->nullable();
            $table->enum('status', ['ACTIVE', 'INACTIVE'])->default('ACTIVE')->index();
            $table->rememberToken();
            $table->timestamps();
        });

        $newCols = Schema::getColumnListing('users_customer_care_role_tmp');
        $oldCols = Schema::getColumnListing('users');
        $columns = array_values(array_intersect($oldCols, $newCols));
        $quoted = implode(', ', array_map(fn (string $col) => '"'.$col.'"', $columns));
        DB::statement("INSERT INTO users_customer_care_role_tmp ({$quoted}) SELECT {$quoted} FROM users");

        Schema::drop('users');
        Schema::rename('users_customer_care_role_tmp', 'users');

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::table('users')->where('role', 'CUSTOMER_CARE')->update(['role' => 'EMPLOYEE']);
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('MANAGER','TEAM_LEADER','EMPLOYEE','ACCOUNTANT','ASSISTANT','DRIVER','SALES') NOT NULL DEFAULT 'EMPLOYEE'");
    }
};
