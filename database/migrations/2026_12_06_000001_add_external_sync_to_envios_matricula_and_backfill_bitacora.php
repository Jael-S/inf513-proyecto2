<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('envios_matricula', function (Blueprint $table) {
            if (!Schema::hasColumn('envios_matricula', 'origen_registro')) {
                $table->string('origen_registro', 30)->default('CRM')->after('id_comprobante');
            }
            if (!Schema::hasColumn('envios_matricula', 'matricula_externa_id')) {
                $table->string('matricula_externa_id', 100)->nullable()->index()->after('origen_registro');
            }
            if (!Schema::hasColumn('envios_matricula', 'estado_externo')) {
                $table->string('estado_externo', 30)->nullable()->after('matricula_externa_id');
            }
        });

        // Backfill de bitácora para leads históricos o sembrados que no tienen registro inicial
        $leadsSinBitacora = DB::table('leads as l')
            ->leftJoin('bitacora as b', 'l.id_lead', '=', 'b.id_lead')
            ->whereNull('b.id_evento')
            ->select('l.id_lead', 'l.created_by', 'l.id_etapa', 'l.id_vendedor', 'l.created_at')
            ->get();

        foreach ($leadsSinBitacora as $lead) {
            $descripcion = $lead->id_vendedor
                ? "Prospecto registrado directamente en el CRM UNEXO (asignado al vendedor #{$lead->id_vendedor})."
                : 'Prospecto registrado directamente en el CRM UNEXO (Bolsa Común).';

            DB::table('bitacora')->insert([
                'id_lead' => $lead->id_lead,
                'id_usuario' => $lead->created_by,
                'tipo' => 'NOTA',
                'descripcion' => $descripcion,
                'id_etapa_anterior' => null,
                'id_etapa_nueva' => $lead->id_etapa,
                'created_at' => $lead->created_at ?? now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('envios_matricula', function (Blueprint $table) {
            $cols = [];
            foreach (['origen_registro', 'matricula_externa_id', 'estado_externo'] as $col) {
                if (Schema::hasColumn('envios_matricula', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
