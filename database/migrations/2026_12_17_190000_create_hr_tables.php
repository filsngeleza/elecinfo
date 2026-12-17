<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ressources humaines (M14) : dossier employé limité au strict nécessaire, spécialités, compétences, certifications,
 * habilitations électriques, équipes, congés, formations, relevé d'heures.
 * Pas de salaire, de pièce d'identité ni de donnée de santé dans la plateforme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique(); // EMP-NNNN
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // compte d'accès éventuel
            $table->string('name');
            $table->string('job_title')->nullable();
            $table->string('department', 60)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('emergency_contact')->nullable(); // nom et téléphone
            $table->date('hired_on')->nullable();
            $table->date('left_on')->nullable();
            $table->string('contract_type', 20)->nullable(); // cdi, cdd, stage, prestataire
            $table->json('specialties')->nullable(); // domaines ELECINFO : affectation des interventions
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('category', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('employee_skill', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level'); // 1 notions, 2 autonome, 3 confirmé, 4 expert
            $table->primary(['employee_id', 'skill_id']);
        });
        Schema::create('employee_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 15); // certification, habilitation
            $table->string('name');                 // certification : intitulé ; habilitation : niveau (B1V, BR, H0…)
            $table->string('issuer')->nullable();
            $table->date('obtained_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // justificatif (GED)
            $table->date('alerted_on')->nullable();
            $table->timestamps();
            $table->index(['kind', 'expires_on']);
        });
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('leader_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('employee_team', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->primary(['team_id', 'employee_id']);
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // annual, sick, unpaid, family, other
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason')->nullable();
            $table->string('status', 15)->default('requested'); // requested, approved, rejected, cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status', 'starts_on']);
        });
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('provider')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('hours', 6, 1)->nullable();
            $table->string('status', 15)->default('planned'); // planned, completed, cancelled
            $table->foreignId('certification_id')->nullable()->constrained('employee_certifications')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('work_logs', function (Blueprint $table) { // heures hors interventions (bureau, atelier, chantier)
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('worked_on');
            $table->decimal('hours', 5, 2);
            $table->string('activity', 20); // bureau, atelier, chantier, formation, deplacement, autre
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'worked_on']);
        });
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('required_clearance', 10)->nullable(); // habilitation exigée (B1V, BR, H1V…)
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $t) => $t->dropConstrainedForeignId('team_id'));
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('team_id');
            $t->dropColumn('required_clearance');
        });
        foreach (['work_logs', 'trainings', 'leave_requests', 'employee_team', 'teams', 'employee_certifications', 'employee_skill', 'skills', 'employees'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
