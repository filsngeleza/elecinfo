<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gestion des projets (M05). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // PRJ-AAAA-NNN
            $table->string('type', 20)->index(); // informatique, electrique, electronique, photovoltaique
            $table->string('title');
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->string('currency', 3)->default('USD');
            $table->text('objectives')->nullable();
            $table->text('scope')->nullable();
            $table->text('deliverables')->nullable();
            $table->text('acceptance_criteria')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->date('baseline_end_date')->nullable(); // date de fin initiale, figée au lancement
            $table->timestamp('budget_frozen_at')->nullable();
            $table->decimal('contract_amount', 14, 2)->default(0); // montant vendu (devis accepté et modifications validées)
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_summary')->nullable();
            $table->text('lessons_learned')->nullable();
            $table->json('final_figures')->nullable(); // bilan financier figé à la clôture
            $table->string('report_frequency', 10)->default('weekly'); // weekly, monthly, none
            $table->date('next_report_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_phases', function (Blueprint $table) { // lots du WBS (arborescence)
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('project_phases')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_phase_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('planned_hours', 8, 2)->default(0);
            $table->string('status', 20)->default('todo')->index(); // todo, in_progress, blocked, done
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->date('late_alerted_on')->nullable();
            $table->timestamps();
        });

        Schema::create('project_task_dependencies', function (Blueprint $table) {
            $table->foreignId('task_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->primary(['task_id', 'depends_on_id']);
        });

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('due_date');
            $table->timestamp('reached_at')->nullable();
            $table->date('late_alerted_on')->nullable();
            $table->timestamps();
        });

        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 60)->nullable();
            $table->unsignedTinyInteger('allocation')->default(100); // % du temps sur la période
            $table->date('from_date');
            $table->date('to_date');
            $table->timestamps();
        });

        Schema::create('tools', function (Blueprint $table) { // outillage et matériel réservables
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_tool_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tool_id', 'from_date', 'to_date']);
        });

        Schema::create('project_budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nature', 20); // materiel, main_oeuvre, sous_traitance, transport, autre
            $table->string('label')->nullable();
            $table->decimal('initial_amount', 14, 2)->default(0); // figé au lancement
            $table->decimal('amount', 14, 2)->default(0); // montant révisé
            $table->timestamps();
        });

        Schema::create('project_budget_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_budget_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_amount', 14, 2);
            $table->decimal('new_amount', 14, 2);
            $table->string('reason');
            $table->foreignId('project_change_request_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nature', 20);
            $table->string('source', 20)->default('achat'); // achat, heures, sortie_stock, autre
            $table->string('label');
            $table->decimal('amount', 14, 2);
            $table->date('spent_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_risks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedTinyInteger('probability'); // 1 à 5
            $table->unsignedTinyInteger('impact'); // 1 à 5
            $table->text('response_plan')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('open'); // open, mitigated, closed
            $table->timestamps();
        });

        Schema::create('project_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('project_phase_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nature', 20)->default('materiel');
            $table->decimal('cost_impact', 14, 2)->default(0);
            $table->decimal('price_impact', 14, 2)->default(0); // montant refacturé au client
            $table->integer('delay_days')->default(0);
            $table->string('status', 20)->default('proposed'); // proposed, approved, rejected
            $table->string('client_approval_name')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // provisional, final
            $table->date('accepted_on');
            $table->string('client_signatory')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // PV signé (M16, verrouillé)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('path');
            $table->boolean('automatic')->default(true);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_reserves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_acceptance_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['project_reserves', 'project_reports', 'project_acceptances', 'project_change_requests', 'project_risks', 'project_expenses', 'project_budget_revisions', 'project_budget_lines', 'project_tool_bookings', 'tools', 'project_members', 'project_milestones', 'project_task_dependencies', 'project_tasks', 'project_phases', 'projects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
