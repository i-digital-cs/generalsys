<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GH-09: operational group overrides, group positions, revision + single-level undo.
 * Additive only — preserves existing gh_driver_list_positions rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gh_driver_list_positions')
            && ! Schema::hasColumn('gh_driver_list_positions', 'operational_group_key')) {
            Schema::table('gh_driver_list_positions', function (Blueprint $table) {
                $table->string('operational_group_key', 40)->nullable()->after('position');
                $table->index(
                    ['driver_user_id', 'list_type', 'operational_group_key'],
                    'idx_gh_dlp_op_group'
                );
            });
        }

        if (! Schema::hasTable('gh_driver_list_group_positions')) {
            Schema::create('gh_driver_list_group_positions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('driver_user_id');
                $table->string('list_type', 16);
                $table->string('group_key', 40);
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();

                $table->unique(
                    ['driver_user_id', 'list_type', 'group_key'],
                    'uq_gh_dlgp_driver_list_group'
                );
                $table->index(
                    ['driver_user_id', 'list_type', 'position'],
                    'idx_gh_dlgp_pos'
                );
                $table->foreign('driver_user_id', 'fk_gh_dlgp_driver')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('gh_driver_list_revisions')) {
            Schema::create('gh_driver_list_revisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('driver_user_id');
                $table->string('list_type', 16);
                $table->unsignedBigInteger('revision')->default(0);
                $table->timestamps();

                $table->unique(['driver_user_id', 'list_type'], 'uq_gh_dlr_driver_list');
                $table->foreign('driver_user_id', 'fk_gh_dlr_driver')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('gh_driver_list_undos')) {
            Schema::create('gh_driver_list_undos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('driver_user_id');
                $table->string('list_type', 16);
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->unsignedBigInteger('before_revision');
                $table->unsignedBigInteger('after_revision');
                $table->json('snapshot');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();

                $table->unique(['driver_user_id', 'list_type'], 'uq_gh_dlu_driver_list');
                $table->index(['driver_user_id', 'list_type', 'after_revision'], 'idx_gh_dlu_rev');
                $table->foreign('driver_user_id', 'fk_gh_dlu_driver')
                    ->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('actor_user_id', 'fk_gh_dlu_actor')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gh_driver_list_undos');
        Schema::dropIfExists('gh_driver_list_revisions');
        Schema::dropIfExists('gh_driver_list_group_positions');

        if (Schema::hasTable('gh_driver_list_positions')
            && Schema::hasColumn('gh_driver_list_positions', 'operational_group_key')) {
            Schema::table('gh_driver_list_positions', function (Blueprint $table) {
                $table->dropIndex('idx_gh_dlp_op_group');
                $table->dropColumn('operational_group_key');
            });
        }
    }
};
