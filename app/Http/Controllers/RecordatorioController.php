<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Recordatorio;
use App\Services\RecordatorioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RecordatorioController extends Controller
{
    public function __construct(
        protected RecordatorioService $recordatorioService
    ) {}

    public function index(Request $request): Response
    {
        $recordatorios = $this->recordatorioService->listarPorUsuario($request->user());

        return Inertia::render('Recordatorios/Index', [
            'recordatorios' => $recordatorios,
        ]);
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        Gate::authorize('manageReminders', $lead);

        $validated = $request->validate([
            'fecha_hora' => 'required|date|after_or_equal:now',
            'descripcion' => 'required|string|max:255',
        ]);

        $validated['id_lead'] = $id;

        $this->recordatorioService->crear($validated, $request->user()->id_usuario);

        return redirect()->back()->with('success', 'Recordatorio agendado exitosamente.');
    }

    public function completar(int $id, Request $request): RedirectResponse
    {
        $recordatorio = Recordatorio::with('lead')->findOrFail($id);
        $user = $request->user();

        $esPropietario = (int) $recordatorio->id_usuario === (int) $user->id_usuario;
        $autorizadoPorLead = $recordatorio->lead && Gate::allows('manageReminders', $recordatorio->lead);

        if (!$esPropietario && !$autorizadoPorLead) {
            abort(403, 'No tiene autorizacion para completar este recordatorio.');
        }

        $this->recordatorioService->cambiarEstado($recordatorio, 'COMPLETADO', $user->id_usuario);

        return redirect()->back()->with('success', 'Recordatorio marcado como completado.');
    }
}
