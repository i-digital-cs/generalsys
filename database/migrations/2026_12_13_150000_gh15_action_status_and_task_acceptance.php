<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GH-15: persist ACTION lifecycle status + pickup acceptance / pending arrangement.
 * Existing PICKUP rows are unchanged. No fabricated acceptance history.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE gh_orders MODIFY status ENUM('LATER','ACTION','PICKUP','WORKING','DELIVERY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'LATER'");
        }

        Schema::create('gh_ops_task_acceptance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('gh_orders')->cascadeOnDelete();
            $table->string('task_type', 16);
            $table->timestamp('accepted_at');
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('accepted_role', 32);
            $table->string('arrangement_status', 24);
            $table->boolean('driver_visible')->default(false);
            $table->timestamp('sequenced_at')->nullable();
            $table->foreignId('sequenced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['order_id', 'task_type'], 'uq_gh_ops_task_acceptance');
            $table->index(['arrangement_status', 'driver_visible'], 'idx_gh_ops_accept_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gh_ops_task_acceptance');

        $driver = Schema::getConnection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::table('gh_orders')->where('status', 'ACTION')->update(['status' => 'LATER']);
            DB::statement("ALTER TABLE gh_orders MODIFY status ENUM('LATER','PICKUP','WORKING','DELIVERY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'LATER'");
        }
    }
};
