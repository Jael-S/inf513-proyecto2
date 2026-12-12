<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ComprobantePago extends Model
{
    protected $table = 'comprobantes_pago';
    protected $primaryKey = 'id_comprobante';

    protected $fillable = [
        'id_lead',
        'id_interes',
        'subido_por',
        'archivo_url',
        'tipo_archivo',
        'monto',
        'metodo_pago',
        'referencia_transaccion',
        'estado',
        'revisado_por',
        'fecha_revision',
        'comentario_rechazo',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'fecha_revision' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'id_lead', 'id_lead');
    }

    public function interes(): BelongsTo
    {
        return $this->belongsTo(LeadInteres::class, 'id_interes', 'id_interes');
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subido_por', 'id_usuario');
    }

    public function revisadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por', 'id_usuario');
    }

    public function envioMatricula(): HasOne
    {
        return $this->hasOne(EnvioMatricula::class, 'id_comprobante', 'id_comprobante');
    }

    /**
     * Accesor para servir el comprobante mediante la ruta protegida de Laravel.
     */
    public function getArchivoUrlAttribute(?string $value): string
    {
        if (!$value) {
            return '';
        }
        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }
        if ($this->id_comprobante) {
            return '/pagos/' . $this->id_comprobante . '/archivo';
        }
        return '';
    }
}
