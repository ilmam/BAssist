<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index the columns that rows are looked up by but that no index starts with.
 * SQLite does not index foreign keys on its own; MySQL does, so existing ones are skipped.
 */
return new class extends Migration
{
    private const INDEXES = [
        'workspaces' => ['tenant_id'],
        'projects' => ['workspace_id'],
        'users' => ['tenant_id', 'role_id'],
        'project_user' => ['user_id'],
        'brief_project' => ['project_id'],
        'features' => ['change_request_id', 'swimlane_flow_step_id'],
        'functional_requirements' => ['change_request_id', 'swimlane_flow_step_id'],
        'non_functional_requirements' => ['change_request_id'],
        'functional_requirement_screen' => ['functional_requirement_id'],
        'screen_elements' => ['screen_id', 'functional_requirement_id', 'parent_id'],
        'comments' => ['parent_id'],
        'raci_items' => ['project_id'],
        'raci_assignments' => ['project_id', 'stakeholder_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && ! Schema::hasIndex($table, [$column])) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($column, self::name($table, $column)));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasIndex($table, self::name($table, $column))) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex(self::name($table, $column)));
                }
            }
        }
    }

    private static function name(string $table, string $column): string
    {
        return "{$table}_{$column}_lookup";
    }
};
