<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\LinksExpense;
use App\Http\Controllers\Controller;
use App\Models\Home;
use App\Models\HomeProject;
use App\Models\HomeProjectExpense;
use App\Models\HomeProjectQuote;
use App\Models\HomeProjectTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mi casa · Proyectos y remodelaciones: presupuesto vs gasto real, cotizaciones y etapas. */
class HomeProjectController extends Controller
{
    use LinksExpense;

    /** Etapas sugeridas al crear un proyecto según su tipo (se pueden editar). */
    public const STAGES = [
        'remodelacion' => ['Definir qué se quiere y presupuesto', 'Pedir al menos 3 cotizaciones', 'Elegir proveedor y firmar acuerdo', 'Comprar material', 'Obra', 'Revisión final y pago'],
        'ampliacion' => ['Definir proyecto y presupuesto', 'Revisar permisos de construcción', 'Pedir al menos 3 cotizaciones', 'Elegir proveedor y firmar acuerdo', 'Cimentación y estructura', 'Acabados', 'Revisión final y pago'],
        'mejora' => ['Definir qué se quiere y presupuesto', 'Cotizar', 'Comprar / contratar', 'Instalación', 'Revisión final'],
        'reparacion' => ['Diagnóstico', 'Cotizar', 'Reparación', 'Revisión final y garantía'],
    ];

    private function detail(Home $home): array
    {
        return app(HomeController::class)->detail($home);
    }

    private function authorizeProject(HomeProject $project): void
    {
        $this->authorizeOwner($project);
    }

    // ---- Proyectos ----

    public function store(Request $request, Home $home)
    {
        $this->authorizeOwner($home);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $home, $data) {
            $p = $home->projects()->create($data + ['user_id' => $request->user()->id]);
            if ($request->boolean('seed_stages', true)) {
                foreach (self::STAGES[$p->category] ?? self::STAGES['mejora'] as $k => $name) {
                    $p->tasks()->create(['name' => $name, 'sort' => $k]);
                }
            }
        });
        return response()->json($this->detail($home), 201);
    }

    public function update(Request $request, HomeProject $project)
    {
        $this->authorizeProject($project);
        $data = $this->validated($request);
        // Al marcarlo terminado se pone la fecha de fin si no la tiene.
        if ($data['status'] === 'terminado' && empty($data['end_date'])) {
            $data['end_date'] = now()->toDateString();
        }
        $project->update($data);
        return $this->detail($project->home);
    }

    /** Borra el proyecto con sus cotizaciones y etapas. Sus gastos ya registrados en Movimientos se conservan. */
    public function destroy(HomeProject $project)
    {
        $this->authorizeProject($project);
        $home = $project->home;
        $project->delete(); // cotizaciones, gastos y etapas se borran en cascada
        return $this->detail($home);
    }

    // ---- Cotizaciones ----

    public function storeQuote(Request $request, HomeProject $project)
    {
        $this->authorizeProject($project);
        $project->quotes()->create($this->validatedQuote($request));
        if ($project->status === 'idea') $project->update(['status' => 'cotizando']);
        return $this->detail($project->home);
    }

    public function updateQuote(Request $request, HomeProjectQuote $quote)
    {
        $project = $quote->project;
        $this->authorizeProject($project);
        $quote->update($this->validatedQuote($request));
        return $this->detail($project->home);
    }

    /** Elegir una cotización: queda como presupuesto (si no tenías) y su proveedor como el del proyecto. */
    public function chooseQuote(HomeProjectQuote $quote)
    {
        $project = $quote->project;
        $this->authorizeProject($project);
        DB::transaction(function () use ($project, $quote) {
            $was = $quote->chosen;
            $project->quotes()->update(['chosen' => false]);
            if (! $was) {
                $quote->update(['chosen' => true]);
                $project->update(['budget' => $project->budget ?? $quote->amount, 'provider_id' => $quote->provider_id ?? $project->provider_id]);
            }
        });
        return $this->detail($project->home);
    }

    public function destroyQuote(HomeProjectQuote $quote)
    {
        $project = $quote->project;
        $this->authorizeProject($project);
        $quote->delete();
        return $this->detail($project->home);
    }

    // ---- Gastos ----

    public function storeExpense(Request $request, HomeProject $project)
    {
        $this->authorizeProject($project);
        $data = $this->validatedExpense($request);
        $pay = $this->validatedPayment($request);
        DB::transaction(function () use ($request, $project, $data, $pay) {
            $e = $project->expenses()->create($data);
            $this->syncExpense($request, $e, $pay, (float) $data['amount'], $data['date'], "Casa · {$project->name} · {$data['concept']}", 'Vivienda / Renta');
            if (in_array($project->status, ['idea', 'cotizando'], true)) {
                $project->update(['status' => 'en_curso', 'start_date' => $project->start_date ?? $data['date']]);
            }
        });
        return $this->detail($project->home);
    }

    public function updateExpense(Request $request, HomeProjectExpense $expense)
    {
        $project = $expense->project;
        $this->authorizeProject($project);
        $data = $this->validatedExpense($request);
        $pay = $this->validatedPayment($request);
        DB::transaction(function () use ($request, $project, $expense, $data, $pay) {
            $expense->update($data);
            $this->syncExpense($request, $expense, $pay, (float) $data['amount'], $data['date'], "Casa · {$project->name} · {$data['concept']}", 'Vivienda / Renta');
        });
        return $this->detail($project->home);
    }

    public function destroyExpense(HomeProjectExpense $expense)
    {
        $project = $expense->project;
        $this->authorizeProject($project);
        DB::transaction(fn () => $this->deleteWithExpense($expense));
        return $this->detail($project->home);
    }

    // ---- Etapas ----

    public function storeTask(Request $request, HomeProject $project)
    {
        $this->authorizeProject($project);
        $data = $request->validate(['name' => 'required|string|max:150']);
        $project->tasks()->create($data + ['sort' => (int) $project->tasks()->max('sort') + 1]);
        return $this->detail($project->home);
    }

    public function updateTask(Request $request, HomeProjectTask $task)
    {
        $project = $task->project;
        $this->authorizeProject($project);
        $task->update($request->validate(['name' => 'sometimes|required|string|max:150', 'done' => 'sometimes|boolean']));
        return $this->detail($project->home);
    }

    public function destroyTask(HomeProjectTask $task)
    {
        $project = $task->project;
        $this->authorizeProject($project);
        $task->delete();
        return $this->detail($project->home);
    }

    /** Al borrar la casa: proyectos y todo lo suyo (los gastos de Movimientos se conservan). */
    public static function deleteAllFor(Home $home): void
    {
        $home->projects()->get()->each->delete();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:120',
            'category' => ['required', Rule::in(HomeProject::CATEGORIES)],
            'status' => ['required', Rule::in(HomeProject::STATUSES)],
            'budget' => 'nullable|numeric|min:0|max:999999999',
            'start_date' => 'nullable|date',
            'target_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'provider_id' => ['nullable', $this->ownedExists('home_providers')],
            'adds_value' => 'boolean',
            'notes' => 'nullable|string|max:4000',
        ], ['name.required' => 'Ponle nombre al proyecto.']);
    }

    private function validatedQuote(Request $request): array
    {
        $data = $request->validate([
            'provider_id' => ['nullable', $this->ownedExists('home_providers')],
            'provider_name' => 'nullable|required_without:provider_id|string|max:100',
            'amount' => 'required|numeric|gt:0|max:999999999',
            'includes' => 'nullable|string|max:500',
            'date' => 'nullable|date',
        ], ['provider_name.required_without' => 'Indica de quién es la cotización.', 'amount.required' => 'Indica el monto.']);
        return $data;
    }

    private function validatedExpense(Request $request): array
    {
        return $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'concept' => 'required|string|max:150',
            'amount' => 'required|numeric|gt:0|max:999999999',
            'provider_id' => ['nullable', $this->ownedExists('home_providers')],
        ], ['concept.required' => '¿En qué se gastó? (ej. material, mano de obra)', 'date.before_or_equal' => 'La fecha no puede ser futura.']);
    }
}
