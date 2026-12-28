<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manajemen Perubahan: pengembangan skill karyawan. Data yang masih dipakai tabel lain tidak bisa dihapus. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_skills', function (Blueprint $t) {
            $t->increments('id');
            $t->string('skill_name', 150);
            $t->string('category', 100);
            $t->text('description')->nullable();
            $t->string('status', 50)->default('Active');
            $t->timestamps();
        });

        Schema::create('employee_training', function (Blueprint $t) {
            $t->increments('id');
            $t->string('training_name', 200);
            $t->string('training_type', 50);
            $t->string('trainer', 150);
            $t->text('description')->nullable();
            $t->date('start_date');
            $t->date('end_date');
            $t->string('training_status', 50)->default('Planned');
            $t->timestamps();
        });

        Schema::create('employee_change_management', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('employee_id')->index()->comment('users.id');
            $t->unsignedInteger('skill_id');
            $t->unsignedInteger('training_id')->nullable();
            $t->string('current_level', 50);
            $t->string('target_level', 50);
            $t->text('change_reason');
            $t->string('mentor', 150)->nullable();
            $t->date('start_date');
            $t->date('target_date');
            $t->integer('progress')->default(0)->comment('persen');
            $t->string('status', 50)->default('Planned');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->foreign('skill_id')->references('id')->on('employee_skills')->restrictOnDelete();
            $t->foreign('training_id')->references('id')->on('employee_training')->restrictOnDelete();
        });

        Schema::create('employee_skill_evaluations', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('change_management_id');
            $t->string('evaluation_type', 50);
            $t->string('skill_level', 50);
            $t->decimal('score', 5, 2);
            $t->date('evaluation_date');
            $t->string('evaluator', 150);
            $t->text('evaluation_notes')->nullable();
            $t->text('recommendation')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->foreign('change_management_id')->references('id')->on('employee_change_management')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['skill_evaluations', 'change_management', 'training', 'skills'] as $t) {
            Schema::dropIfExists("employee_{$t}");
        }
    }
};
