<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GH-09 V2: canonical mixed PICKUP+DELIVERY operational sequence (global, cross-driver).
 * Additive only — does not drop gh_driver_list_* (legacy retained, no longer writable SSOT).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gh_ops_global_revisions')) {
            Schema::create('gh_ops_global_revisions', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('revision')->default(0);
                $table->timestamps();
            });
            DB::table('gh_ops_global_revisions')->insert([
                'id' => 1,
                'revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('gh_ops_task_positions')) {
            Schema::create('gh_ops_task_positions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('gh_orders')->cascadeOnDelete();
                $table->string('task_type', 16); // PICKUP | DELIVERY
                $table->unsignedInteger('position')->default(0);
                $table->string('operational_group_key', 40)->nullable();
                $table->timestamps();

                $table->unique(['order_id', 'task_type'], 'uq_gh_ops_task');
                $table->index(['position'], 'idx_gh_ops_task_pos');
                $table->index(['task_type', 'position'], 'idx_gh_ops_task_type_pos');
            });
        }

        if (! Schema::hasTable('gh_ops_task_group_positions')) {
            Schema::create('gh_ops_task_group_positions', function (Blueprint $table) {
                $table->id();
                $table->string('group_key', 40);
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();

                $table->unique(['group_key'], 'uq_gh_ops_task_group');
                $table->index(['position'], 'idx_gh_ops_task_group_pos');
            });
        }

        if (! Schema::hasTable('gh_ops_global_undos')) {
            Schema::create('gh_ops_global_undos', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('before_revision');
                $table->unsignedBigInteger('after_revision');
                $table->json('snapshot');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
            });
        }

        $this->bootstrapFromLegacyDriverLists();
    }

    /**
     * Deterministic merge of independent driver/phase lists into one mixed sequence.
     * Historical cross-driver mixed intent never existed — concat preserves per-driver relatives.
     */
    private function bootstrapFromLegacyDriverLists(): void
    {
        if (! Schema::hasTable('gh_driver_list_positions')) {
            return;
        }
        if (DB::table('gh_ops_task_positions')->exists()) {
            return;
        }

        $rows = DB::table('gh_driver_list_positions')
            ->orderBy('driver_user_id')
            ->orderBy('list_type')
            ->orderBy('position')
            ->get(['order_id', 'list_type', 'position', 'operational_group_key', 'driver_user_id']);

        if ($rows->isEmpty()) {
            return;
        }

        $now = now();
        $flat = 0;
        $insert = [];
        $seen = [];
        $groupOrder = [];

        foreach ($rows as $row) {
            $type = (string) $row->list_type;
            if (! in_array($type, ['PICKUP', 'DELIVERY'], true)) {
                continue;
            }
            $key = ((int) $row->order_id).':'.$type;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $op = $row->operational_group_key;
            $insert[] = [
                'order_id' => (int) $row->order_id,
                'task_type' => $type,
                'position' => $flat++,
                'operational_group_key' => is_string($op) && $op !== '' ? $op : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $gk = is_string($op) && $op !== '' ? $op : null;
            if ($gk !== null && ! isset($groupOrder[$gk])) {
                $groupOrder[$gk] = count($groupOrder);
            }
        }

        foreach (array_chunk($insert, 100) as $chunk) {
            DB::table('gh_ops_task_positions')->insert($chunk);
        }

        $groupRows = [];
        foreach ($groupOrder as $gk => $pos) {
            $groupRows[] = [
                'group_key' => $gk,
                'position' => $pos,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($groupRows, 100) as $chunk) {
            DB::table('gh_ops_task_group_positions')->insert($chunk);
        }

        DB::table('gh_ops_global_revisions')->where('id', 1)->update([
            'revision' => 1,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gh_ops_global_undos');
        Schema::dropIfExists('gh_ops_task_group_positions');
        Schema::dropIfExists('gh_ops_task_positions');
        Schema::dropIfExists('gh_ops_global_revisions');
    }
};
