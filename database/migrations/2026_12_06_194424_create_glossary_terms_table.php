<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glossary_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->string('term');
            $table->text('definition');
            $table->text('aliases')->nullable();
            $table->text('avoid')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        $templates = DB::table('role_entity_permissions')->where('entity', 'BusinessRule')->get();

        foreach ($templates as $template) {
            DB::table('role_entity_permissions')->updateOrInsert(
                ['role_id' => $template->role_id, 'entity' => 'GlossaryTerm'],
                [
                    'can_view' => $template->can_view,
                    'can_create' => $template->can_create,
                    'can_update' => $template->can_update,
                    'can_delete' => $template->can_delete,
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('role_entity_permissions')->where('entity', 'GlossaryTerm')->delete();
        Schema::dropIfExists('glossary_terms');
    }
};
