<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->integer('exercise_id')->nullable();
            if (class_exists(\Doctrine\DBAL\Driver::class) || DB::getDriverName() !== 'mysql') {
                $table->integer('test_pack_id')->nullable()->change();
            }
        });

        if (!class_exists(\Doctrine\DBAL\Driver::class) && DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `exams` MODIFY `test_pack_id` INT NULL');
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropColumns('exams', 'exercise_id');
    }
};
