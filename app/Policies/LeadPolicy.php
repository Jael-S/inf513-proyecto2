<?php

namespace App\Policies;

use App\Models\CoordinadorVersion;
use App\Models\Lead;
use App\Models\Usuario;

class LeadPolicy
{
    public function view(Usuario $user, Lead $lead): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCoordinador()) {
            return $this->coordinadorTieneAlcance($user, $lead);
        }

        if ($user->isVendedor()) {
            return (!is_null($lead->id_vendedor) && (int) $lead->id_vendedor === (int) $user->id_usuario)
                || $lead->esBolsaComun();
        }

        return false;
    }

    public function update(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function manageInterests(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function managePayments(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function manageNotes(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function manageReminders(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function sendPaymentInstructions(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function changeStage(Usuario $user, Lead $lead): bool
    {
        return $this->puedeGestionar($user, $lead);
    }

    public function reactivate(Usuario $user, Lead $lead): bool
    {
        return $user->isAdmin();
    }

    protected function puedeGestionar(Usuario $user, Lead $lead): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCoordinador()) {
            return $this->coordinadorTieneAlcance($user, $lead);
        }

        if ($user->isVendedor()) {
            return !is_null($lead->id_vendedor)
                && (int) $lead->id_vendedor === (int) $user->id_usuario;
        }

        return false;
    }

    protected function coordinadorTieneAlcance(Usuario $user, Lead $lead): bool
    {
        if (!is_null($lead->created_by) && (int) $lead->created_by === (int) $user->id_usuario) {
            return true;
        }

        $versionIds = CoordinadorVersion::where('id_usuario', $user->id_usuario)
            ->pluck('id_version_externo')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (empty($versionIds)) {
            return false;
        }

        if ($lead->relationLoaded('intereses')) {
            return $lead->intereses->contains(static function ($interes) use ($versionIds): bool {
                return $interes->tipo === 'PROGRAMA'
                    && !is_null($interes->id_version_externo)
                    && in_array((int) $interes->id_version_externo, $versionIds, true);
            });
        }

        return $lead->intereses()
            ->where('tipo', 'PROGRAMA')
            ->whereIn('id_version_externo', $versionIds)
            ->exists();
    }
}
