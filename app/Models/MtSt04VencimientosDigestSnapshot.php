<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Snapshot del digest MT-ST-04 de exámenes en alerta (hash + conteos + resultado del envío).
 */
class MtSt04VencimientosDigestSnapshot extends Model
{
    /** Motivos de snapshot / resultado del envío. */
    public const REASON_FIRST = 'first';

    public const REASON_CHANGED = 'changed';

    public const REASON_FORCED = 'forced';

    public const REASON_EMPTY = 'empty';

    public const REASON_UNCHANGED = 'unchanged';

    public const REASON_MAIL_FAILED = 'mail_failed';

    protected $table = 'mt_st_04_vencimientos_digest_snapshots';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'snapshot_hash',
        'employees_count',
        'alerts_count',
        'vencidos_count',
        'vencera_count',
        'sent',
        'sent_at',
        'recipients_count',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent' => 'boolean',
            'sent_at' => 'datetime',
            'employees_count' => 'integer',
            'alerts_count' => 'integer',
            'vencidos_count' => 'integer',
            'vencera_count' => 'integer',
            'recipients_count' => 'integer',
        ];
    }
}
