<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dépenses (M08). Le justificatif est classé dans la GED (catégorie « Justificatif de dépense », réservée à la finance).
 * Une dépense rattachée à un projet alimente aussi les coûts réels du projet (M05), base du calcul de marge.
 */
class ExpenseService
{
    public function __construct(private DocumentService $documents) {}

    public function record(array $data, User $by, ?UploadedFile $receipt = null): Expense
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant doit être positif.']);
        }
        if (! isset(Expense::CATEGORIES[$data['category'] ?? ''])) {
            throw ValidationException::withMessages(['category' => 'Catégorie inconnue.']);
        }
        $currency = $data['currency'] ?? 'USD';
        $rate = ExchangeRate::rateOn($data['spent_on']);
        if ($currency !== 'USD' && $rate === null) {
            throw ValidationException::withMessages(['currency' => 'Aucun taux de change USD/CDF n\'est enregistré à cette date.']);
        }

        return DB::transaction(function () use ($data, $by, $receipt, $amount, $currency, $rate) {
            $expense = Expense::query()->create([
                'label' => $data['label'],
                'category' => $data['category'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'spent_on' => $data['spent_on'],
                'method' => $data['method'] ?? 'cash',
                'currency' => $currency,
                'exchange_rate' => $rate,
                'amount' => $amount,
                'domain' => $data['domain'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $by->id,
            ]);
            if ($expense->project_id) {
                $this->pushToProject($expense);
            }
            if ($receipt) {
                $this->attachReceipt($expense, $receipt, $by);
            }
            Audit::log('expense.recorded', $expense, ['amount' => $amount, 'currency' => $currency, 'receipt' => (bool) $receipt], $by->id);

            return $expense->refresh();
        });
    }

    public function attachReceipt(Expense $expense, UploadedFile $file, User $by): Expense
    {
        if ($expense->document_id) {
            $this->documents->addVersion($expense->receipt, $file, $by, 'Nouveau justificatif');
        } else {
            $doc = $this->documents->create([
                'title' => 'Justificatif : '.$expense->label.' ('.$expense->spent_on->format('d/m/Y').')',
                'category' => 'justificatif',
                'documentable_type' => $expense->getMorphClass(),
                'documentable_id' => $expense->id,
            ], $file, $by);
            $expense->update(['document_id' => $doc->id]);
        }

        return $expense;
    }

    /** Reporte la dépense dans les coûts réels du projet, convertie dans la devise du projet. */
    private function pushToProject(Expense $expense): void
    {
        $project = Project::query()->findOrFail($expense->project_id);
        $amount = (float) $expense->amount;
        if ($project->currency !== $expense->currency) {
            $rate = (float) $expense->exchange_rate;
            if ($rate <= 0) {
                throw ValidationException::withMessages(['currency' => 'Taux de change manquant pour convertir la dépense dans la devise du projet.']);
            }
            $amount = $expense->currency === 'CDF' ? $amount / $rate : $amount * $rate;
        }
        $pe = $project->expenses()->create([
            'nature' => Expense::PROJECT_NATURE[$expense->category] ?? 'autre',
            'source' => 'achat',
            'label' => $expense->label,
            'amount' => round($amount, 2),
            'spent_on' => $expense->spent_on,
            'user_id' => $expense->recorded_by,
        ]);
        $expense->update(['project_expense_id' => $pe->id]);
    }
}
