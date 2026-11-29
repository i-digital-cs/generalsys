<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P1 performance: navbar unreadNotifications()->count() was EXPLAIN type=ALL
 * over ~17k rows. Composite matches predicate
 * (notifiable_type, notifiable_id, read_at IS NULL).
 *
 * Existing morphs index (notifiable_type, notifiable_id) is retained for
 * latest-five / inbox listing. No row data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        if ($this->indexExists('notifications_notifiable_unread_index')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(
                ['notifiable_type', 'notifiable_id', 'read_at'],
                'notifications_notifiable_unread_index'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        if (! $this->indexExists('notifications_notifiable_unread_index')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_notifiable_unread_index');
        });
    }

    private function indexExists(string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('notifications')");
            foreach ($rows as $row) {
                $row = (array) $row;
                if (($row['name'] ?? '') === $name) {
                    return true;
                }
            }

            return false;
        }

        $rows = DB::select('SHOW INDEX FROM notifications WHERE Key_name = ?', [$name]);

        return $rows !== [];
    }
};
