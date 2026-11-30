<?php

namespace Tests\Feature\Calidad;

use App\Mail\MtGi11EstadoCambiadoMail;
use App\Mail\MtGi11SolicitudCreadaMail;
use App\Models\Calidad\MtGi11CargoResponsable;
use App\Models\Calidad\MtGi11Estado;
use App\Models\Calidad\MtGi11Proceso;
use App\Models\Calidad\MtGi11Solicitud;
use App\Models\Calidad\MtGi11TipoDocumento;
use App\Models\Calidad\MtGi11TipoSolicitud;
use App\Models\NotificationEmail;
use App\Models\NotificationType;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Correos del tablero MT-GI-11: aviso a Calidad en el alta y aviso al
 * solicitante cuando cambia el estado.
 */
class MtGi11NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private User $solicitante;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->editor = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->editor->givePermissionTo([
            'view.board.calidad.mt_gi_11',
            'mt_gi_11.matriz.view',
            'mt_gi_11.matriz.edit',
            'mt_gi_11.view_all',
        ]);

        $this->solicitante = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
            'email' => 'solicitante@example.com',
        ]);
        $this->solicitante->givePermissionTo([
            'view.board.calidad.mt_gi_11',
            'mt_gi_11.matriz.view',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'fecha_solicitud' => now()->toDateString(),
            'proceso_id' => MtGi11Proceso::query()->firstOrFail()->id,
            'tipo_documento_id' => MtGi11TipoDocumento::query()->firstOrFail()->id,
            'tipo_solicitud_id' => MtGi11TipoSolicitud::query()->firstOrFail()->id,
            'cargo_responsable_id' => MtGi11CargoResponsable::query()->firstOrCreate(
                ['code' => 'JEFE'],
                ['name' => 'JEFE DE PROCESO', 'is_active' => true],
            )->id,
            'estado_id' => MtGi11Estado::query()->where('code', 'PENDIENTE')->firstOrFail()->id,
            'consecutivo' => 'MT-GI-11-500',
            'nombre_documento' => 'procedimiento notificado',
            'codigo_actual' => 'PR-GI-09',
            'version_actual' => '01',
            'justificacion' => 'se requiere estandarizar el documento',
            'responsable_proceso' => 'ana gomez',
        ], $overrides);
    }

    /**
     * Asigna correos configurables al aviso de alta MT-GI-11.
     */
    private function configureRecipients(string ...$emails): void
    {
        $type = NotificationType::query()
            ->where('module', 'calidad')
            ->where('slug', 'mt_gi_11_solicitud_creada')
            ->firstOrFail();

        foreach ($emails as $email) {
            $model = NotificationEmail::query()->firstOrCreate(
                ['name' => $email],
                ['is_active' => true, 'sort_order' => 0],
            );

            $type->notificationEmails()->syncWithoutDetaching([$model->id]);
        }
    }

    public function test_alta_notifies_configured_calidad_recipients(): void
    {
        Mail::fake();
        $this->configureRecipients('calidad@example.com');

        // Cualquier usuario con permiso de consulta puede crear (cualquier tipo de solicitud).
        $this->actingAs($this->solicitante)
            ->post(route('calidad.mt-gi-11.matriz.store'), $this->payload())
            ->assertRedirect();

        Mail::assertQueued(MtGi11SolicitudCreadaMail::class, function (MtGi11SolicitudCreadaMail $mail): bool {
            return $mail->hasTo('calidad@example.com')
                && $mail->solicitud->consecutivo === 'MT-GI-11-500';
        });
    }

    public function test_alta_notification_uses_fallback_when_no_recipients_configured(): void
    {
        Mail::fake();

        $this->actingAs($this->solicitante)
            ->post(route('calidad.mt-gi-11.matriz.store'), $this->payload())
            ->assertRedirect();

        Mail::assertQueued(MtGi11SolicitudCreadaMail::class, function (MtGi11SolicitudCreadaMail $mail): bool {
            return $mail->hasTo((string) config('notifications.fallback_recipient'));
        });
    }

    public function test_estado_change_notifies_the_requester(): void
    {
        Mail::fake();

        $solicitud = MtGi11Solicitud::query()->create($this->payload() + [
            'created_by' => $this->solicitante->id,
            'updated_by' => $this->solicitante->id,
        ]);

        $enRevision = MtGi11Estado::query()->where('code', 'EN_REVISION')->firstOrFail()->id;

        $this->actingAs($this->editor)
            ->patch(route('calidad.mt-gi-11.matriz.update', $solicitud), $this->payload([
                'estado_id' => $enRevision,
            ]))
            ->assertRedirect();

        Mail::assertQueued(MtGi11EstadoCambiadoMail::class, function (MtGi11EstadoCambiadoMail $mail): bool {
            return $mail->hasTo('solicitante@example.com')
                && $mail->estadoAnterior === 'PENDIENTE'
                && $mail->estadoNuevo === 'EN REVISIÓN';
        });
    }

    public function test_edit_without_estado_change_does_not_notify(): void
    {
        Mail::fake();

        $solicitud = MtGi11Solicitud::query()->create($this->payload() + [
            'created_by' => $this->solicitante->id,
            'updated_by' => $this->solicitante->id,
        ]);

        $this->actingAs($this->editor)
            ->patch(route('calidad.mt-gi-11.matriz.update', $solicitud), $this->payload([
                'nombre_documento' => 'otro nombre',
            ]))
            ->assertRedirect();

        Mail::assertNotQueued(MtGi11EstadoCambiadoMail::class);
    }

    public function test_estado_notification_type_is_admin_configurable(): void
    {
        $type = NotificationType::query()
            ->where('module', 'calidad')
            ->where('slug', 'mt_gi_11_solicitud_creada')
            ->firstOrFail();

        $this->assertSame('Nueva solicitud de estandarización (MT-GI-11)', $type->label);
        $this->assertContains(
            'mt_gi_11_solicitud_creada',
            config('notifications.admin_configurable.calidad', []),
        );
        $this->assertSame('Calidad', config('notifications.modules.calidad'));
    }
}
