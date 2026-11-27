<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rqc_item_defects', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('qty');
            $table->text('action_plan')->nullable()->after('photo');
            $table->string('photo_action_plan')->nullable()->after('action_plan');
            $table->string('stop_line_duration')->nullable()->after('photo_action_plan');
            $table->text('root_cause')->nullable()->after('stop_line_duration');
            $table->text('corrective')->nullable()->after('root_cause');
        });

        DB::statement('
            UPDATE rqc_item_defects
            INNER JOIN rqc_items ON rqc_items.id = rqc_item_defects.rqc_item_id
            SET
                rqc_item_defects.photo = rqc_items.photo,
                rqc_item_defects.action_plan = rqc_items.action_plan,
                rqc_item_defects.photo_action_plan = rqc_items.photo_action_plan,
                rqc_item_defects.stop_line_duration = rqc_items.stop_line_duration,
                rqc_item_defects.root_cause = rqc_items.root_cause,
                rqc_item_defects.corrective = rqc_items.corrective
            WHERE rqc_item_defects.qty > 0
        ');
    }

    public function down(): void
    {
        Schema::table('rqc_item_defects', function (Blueprint $table) {
            $table->dropColumn([
                'photo',
                'action_plan',
                'photo_action_plan',
                'stop_line_duration',
                'root_cause',
                'corrective',
            ]);
        });
    }
};
