<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Screen flow as data (docs/screen-flow.md): a click on a screen element leads to another
 * screen, and a journey is an ordered list of steps that each point at a screen.
 */
return new class extends Migration
{
    private const ENTITIES = ['Journey', 'JourneyStep'];

    public function up(): void
    {
        Schema::table('screen_elements', function (Blueprint $table) {
            // The click: where this element leads. Any element can lead somewhere (a tile is a column).
            $table->foreignId('target_screen_id')->nullable()->constrained('screens')->nullOnDelete();
            // When the click only applies to some users or data ("official Toyota", "user holds both brands").
            $table->string('target_condition')->nullable();
        });

        Schema::create('journeys', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('project_id')->constrained();
            $table->string('actor')->nullable();
            $table->text('goal')->nullable();
            $table->foreignId('status_id')->nullable()->constrained('statuses');
            $this->audit($table);
        });

        Schema::create('journey_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('journey_id')->constrained('journeys')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('screen_id')->constrained('screens');
            // The click that led here, on the previous step's screen.
            $table->foreignId('via_element_id')->nullable()->constrained('screen_elements')->nullOnDelete();
            $table->string('phase')->nullable();
            $table->text('note')->nullable();
            $this->audit($table);
            $table->index(['journey_id', 'position']);
        });

        $templates = DB::table('role_entity_permissions')->where('entity', 'Screen')->get();

        foreach ($templates as $template) {
            foreach (self::ENTITIES as $entity) {
                DB::table('role_entity_permissions')->updateOrInsert(
                    ['role_id' => $template->role_id, 'entity' => $entity],
                    [
                        'can_view' => $template->can_view,
                        'can_create' => $template->can_create,
                        'can_update' => $template->can_update,
                        'can_delete' => $template->can_delete,
                    ],
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('role_entity_permissions')->whereIn('entity', self::ENTITIES)->delete();
        Schema::dropIfExists('journey_steps');
        Schema::dropIfExists('journeys');

        Schema::table('screen_elements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_screen_id');
            $table->dropColumn('target_condition');
        });
    }

    private function audit(Blueprint $table): void
    {
        $table->timestamps();
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->softDeletes();
    }
};
