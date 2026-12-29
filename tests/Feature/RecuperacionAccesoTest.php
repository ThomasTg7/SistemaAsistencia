<?php

namespace Tests\Feature;

use App\Models\Ajustes;
use App\Models\ScheduledReportConfig;
use App\Models\Usuario;
use App\Notifications\ConfirmarCorreo;
use App\Notifications\RecuperarClave;
use App\Support\AccesoCuenta;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecuperacionAccesoTest extends TestCase
{
    use RefreshDatabase;

    private ?string $directorioSesiones = null;

    protected function tearDown(): void
    {
        if ($this->directorioSesiones !== null) {
            foreach (glob($this->directorioSesiones.DIRECTORY_SEPARATOR.'*') as $archivo) {
                unlink($archivo);
            }
            rmdir($this->directorioSesiones);
        }

        parent::tearDown();
    }

    public function test_correo_desaparece_sin_transporte_y_el_enlace_simulado_recupera_al_unico_admin(): void
    {
        $admin = $this->cuenta('jefa', 'admin');
        $admin->email = 'jefa@example.test';
        $admin->email_verified_at = now();
        $admin->save();

        $this->get(route('login'))->assertOk()->assertDontSee('Olvidé mi contraseña');
        $this->get(route('password.request'))->assertNotFound();
        config(['auth.recuperacion_correo' => true]);
        Notification::fake();
        $this->get(route('login'))->assertSee('Olvidé mi contraseña');

        $this->post(route('password.email'), ['email' => 'desconocida@example.test'])
            ->assertSessionHas('estado', 'Si el correo corresponde a una cuenta activa y verificada, recibirás un enlace.');
        Notification::assertNothingSent();
        $this->post(route('password.email'), ['email' => $admin->email])
            ->assertSessionHas('estado', 'Si el correo corresponde a una cuenta activa y verificada, recibirás un enlace.');
        $notificacion = Notification::sent($admin, RecuperarClave::class)->sole();
        $this->get($notificacion->toMail($admin)->actionUrl)->assertOk()->assertSee('Elegir contraseña');

        $datos = [
            'email' => $admin->email, 'token' => $notificacion->token,
            'password' => 'clave-recuperada', 'password_confirmation' => 'clave-recuperada',
        ];
        $this->post(route('password.update'), $datos)->assertRedirect(route('login'));
        $this->post(route('password.update'), $datos)->assertRedirect(route('password.request'))->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('clave-recuperada', $admin->fresh()->password));
        $this->assertSame(2, $admin->fresh()->version_sesion);

        $this->post(route('password.email'), ['email' => $admin->email]);
        $otroEnlace = Notification::sent($admin, RecuperarClave::class)->last();
        $this->travel(61)->minutes();
        $this->post(route('password.update'), array_replace($datos, ['token' => $otroEnlace->token]))
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('email');
    }

    public function test_cambio_de_correo_conserva_el_canal_hasta_que_se_confirma_el_nuevo(): void
    {
        $cuenta = $this->cuenta('jefa', 'admin');
        $cuenta->email = 'anterior@example.test';
        $cuenta->email_verified_at = now();
        $cuenta->save();
        config(['auth.recuperacion_correo' => true]);
        Notification::fake();

        $this->actingAs($cuenta)->from(route('cuenta'))->post(route('correo.solicitar'), [
            'email' => 'Nueva@example.test', 'current_password' => 'clave-anterior',
        ])->assertRedirect(route('cuenta'))->assertSessionHasNoErrors();
        $this->assertSame('anterior@example.test', $cuenta->fresh()->email);
        $this->assertSame('nueva@example.test', $cuenta->fresh()->email_pendiente);
        $url = null;
        Notification::assertSentOnDemand(ConfirmarCorreo::class, function ($notificacion, $canales, $destino) use (&$url): bool {
            $url = $notificacion->url;

            return $destino->routes['mail'] === 'nueva@example.test';
        });
        $this->get($url)->assertRedirect(route('cuenta'));
        $this->assertSame('nueva@example.test', $cuenta->fresh()->email);
        $this->assertNull($cuenta->fresh()->email_pendiente);
        $this->get($url)->assertForbidden();
    }

    public function test_quitar_el_correo_exige_la_contrasena_actual(): void
    {
        $cuenta = $this->cuentaConCorreo();

        $this->actingAs($cuenta)->from(route('cuenta'))->delete(route('correo.quitar'), ['current_password' => 'incorrecta'])
            ->assertRedirect(route('cuenta'))->assertSessionHasErrorsIn('quitarCorreo', 'current_password');
        $this->delete(route('correo.quitar'))->assertSessionHasErrorsIn('quitarCorreo', 'current_password');

        $this->assertSame('jefa@example.test', $cuenta->fresh()->email);
        $this->assertNotNull($cuenta->fresh()->email_verified_at);
    }

    public function test_quitar_el_correo_invalida_los_enlaces_enviados_y_no_toca_el_envio_de_asistencia(): void
    {
        $cuenta = $this->cuentaConCorreo();
        ScheduledReportConfig::actual()->forceFill(['correo' => 'jefa@example.test', 'hora' => '07:30', 'activo' => true])->save();
        $this->post(route('password.email'), ['email' => 'jefa@example.test']);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->actingAs($cuenta)->post(route('correo.solicitar'), [
            'email' => 'nueva@example.test', 'current_password' => 'clave-anterior',
        ])->assertSessionHasNoErrors();
        $confirmacion = null;
        Notification::assertSentOnDemand(ConfirmarCorreo::class, function ($notificacion) use (&$confirmacion): bool {
            $confirmacion = $notificacion->url;

            return true;
        });

        $this->delete(route('correo.quitar'), ['current_password' => 'clave-anterior'])
            ->assertRedirect(route('cuenta'))->assertSessionHasNoErrors()->assertSessionHas('estado');

        $sinCorreo = $cuenta->fresh();
        $this->assertNull($sinCorreo->email);
        $this->assertNull($sinCorreo->email_verified_at);
        $this->assertNull($sinCorreo->email_pendiente);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->get($confirmacion)->assertForbidden();
        $this->assertNull($cuenta->fresh()->email);
        $config = ScheduledReportConfig::actual();
        $this->assertSame(['jefa@example.test', true], [$config->correo, $config->activo]);
    }

    public function test_mi_cuenta_ofrece_quitar_el_correo_solo_si_hay_uno_confirmado(): void
    {
        $cuenta = $this->cuentaConCorreo();
        $this->actingAs($cuenta)->get(route('cuenta'))->assertOk()->assertSee('Quitar correo');

        $cuenta->forceFill(['email' => null, 'email_verified_at' => null])->save();
        $this->actingAs($cuenta->fresh())->get(route('cuenta'))->assertOk()->assertDontSee('Quitar correo');
    }

    public function test_al_confirmar_el_correo_ofrece_usarlo_para_el_envio_de_asistencia(): void
    {
        $admin = $this->cuenta('jefa', 'admin');
        ScheduledReportConfig::actual()->forceFill(['correo' => 'antiguo@example.test', 'hora' => '07:30', 'activo' => true])->save();

        $this->confirmarCorreo($admin, 'jefa@example.test')->assertSee('id="dialogo-correo-envio"', false)
            ->assertSee('antiguo@example.test');
        $this->assertSame('antiguo@example.test', ScheduledReportConfig::actual()->correo);
        $this->get(route('cuenta'))->assertDontSee('id="dialogo-correo-envio"', false);

        $this->post(route('ajustes.correo.recuperacion'))->assertRedirect(route('cuenta'))->assertSessionHasNoErrors();
        $config = ScheduledReportConfig::actual();
        $this->assertSame(['jefa@example.test', '07:30', true], [$config->correo, $config->hora, $config->activo]);

        // Ya es el mismo correo: no hay nada que preguntar.
        $admin->fresh()->forceFill(['email' => 'otra@example.test'])->save();
        $this->confirmarCorreo($admin->fresh(), 'jefa@example.test')->assertDontSee('id="dialogo-correo-envio"', false);
    }

    public function test_usar_el_correo_de_recuperacion_no_activa_el_envio_ni_pisa_uno_en_curso(): void
    {
        $admin = $this->cuenta('jefa', 'admin');
        $this->actingAs($admin)->post(route('ajustes.correo.recuperacion'))->assertSessionHasErrors('correo');
        $this->assertNull(ScheduledReportConfig::actual()->correo);

        $this->confirmarCorreo($admin, 'jefa@example.test')->assertSee('id="dialogo-correo-envio"', false);
        $this->post(route('ajustes.correo.recuperacion'))->assertSessionHasNoErrors();
        $this->assertFalse(ScheduledReportConfig::actual()->activo);

        ScheduledReportConfig::actual()->forceFill(['correo' => 'antiguo@example.test', 'en_proceso' => ['inicio' => 'x', 'versiones' => []]])->save();
        $this->post(route('ajustes.correo.recuperacion'))->assertSessionHasErrors('correo');
        $this->assertSame('antiguo@example.test', ScheduledReportConfig::actual()->correo);
    }

    public function test_quien_no_administra_no_puede_usar_su_correo_para_el_envio(): void
    {
        $cuenta = $this->cuenta('recepcion');
        $this->confirmarCorreo($cuenta, 'recepcion@example.test')->assertDontSee('id="dialogo-correo-envio"', false);
        $this->post(route('ajustes.correo.recuperacion'))->assertForbidden();
        $this->assertNull(ScheduledReportConfig::actual()->correo);
    }

    public function test_clave_temporal_de_un_solo_ingreso_impide_operar_hasta_el_cambio_y_vence(): void
    {
        $this->usarSesionesPorArchivo();
        $admin = $this->cuenta('jefa', 'admin');
        $cuenta = $this->cuenta('recepcion');
        $sesionAdmin = $this->dispositivo('POST', route('login'), ['usuario' => $admin->usuario, 'password' => 'clave-anterior'])
            ->assertRedirect(route('inicio'));

        $respuesta = $this->dispositivo('POST', route('usuarios.restablecer'), ['usuario' => $cuenta->usuario], $sesionAdmin)
            ->assertOk()->assertSee('Clave temporal');
        $clave = $respuesta->viewData('clave');
        $temporal = $this->dispositivo('POST', route('login'), [
            'usuario' => $cuenta->usuario, 'password' => $clave, 'remember' => 1,
        ])->assertRedirect(route('cuenta'));
        $this->assertNull($temporal->getCookie(Auth::getRecallerName()));
        $this->dispositivo('GET', route('inicio'), [], $temporal)->assertRedirect(route('cuenta'));
        $this->dispositivo('POST', route('asistencia.registrar'), [], $temporal, json: true)->assertForbidden();
        $this->dispositivo('POST', route('login'), ['usuario' => $cuenta->usuario, 'password' => $clave])
            ->assertSessionHasErrors('usuario');

        $renovada = $this->dispositivo('POST', route('password.change'), [
            'current_password' => $clave, 'new_password' => 'otra-clave-permanente',
            'new_password_confirmation' => 'otra-clave-permanente',
        ], $temporal)->assertRedirect(route('cuenta'));
        $this->assertFalse($cuenta->fresh()->requiere_cambio_clave);
        $this->dispositivo('GET', route('cuenta'), [], $renovada)->assertOk();
        $this->dispositivo('GET', route('cuenta'), [], $temporal)->assertRedirect(route('login'));

        $respuesta = $this->dispositivo('POST', route('usuarios.restablecer'), ['usuario' => $cuenta->usuario], $sesionAdmin)->assertOk();
        $this->travel(25)->hours();
        $this->dispositivo('POST', route('login'), ['usuario' => $cuenta->usuario, 'password' => $respuesta->viewData('clave')])
            ->assertSessionHasErrors('usuario');
    }

    public function test_cerrar_dispositivos_y_desactivar_revocan_sesiones_y_cookies_recordadas(): void
    {
        $this->usarSesionesPorArchivo();
        $admin = $this->cuenta('jefa', 'admin');
        $cuenta = $this->cuenta('recepcion');
        $datos = ['usuario' => $cuenta->usuario, 'password' => 'clave-anterior', 'remember' => 1];
        $uno = $this->dispositivo('POST', route('login'), $datos)->assertRedirect(route('inicio'));
        $dos = $this->dispositivo('POST', route('login'), $datos)->assertRedirect(route('inicio'));
        $administracion = $this->dispositivo('POST', route('login'), ['usuario' => $admin->usuario, 'password' => 'clave-anterior'])
            ->assertRedirect(route('inicio'));
        $nombreCookie = Auth::getRecallerName();
        $recordarme = $dos->getCookie($nombreCookie, false)->getValue();
        $this->dispositivo('GET', route('cuenta'), [], $uno)->assertOk();
        $this->dispositivo('GET', route('cuenta'), [], $dos)->assertOk();
        $recordada = $this->dispositivo('GET', route('cuenta'), [], null, [$nombreCookie => $recordarme])->assertOk();

        $this->dispositivo('POST', route('usuarios.cerrar-sesiones'), ['usuario' => $cuenta->usuario], $administracion)->assertRedirect();
        $this->dispositivo('POST', route('asistencia.registrar'), [], $uno, json: true)->assertUnauthorized();
        $this->dispositivo('GET', route('cuenta'), [], $recordada)->assertRedirect(route('login'));
        $this->dispositivo('GET', route('cuenta'), [], null, [$nombreCookie => $recordarme])->assertRedirect(route('login'));

        $nueva = $this->dispositivo('POST', route('login'), $datos)->assertRedirect(route('inicio'));
        $this->dispositivo('POST', route('usuarios.estado'), ['usuario' => $cuenta->usuario, 'activo' => false], $administracion)->assertRedirect();
        $this->dispositivo('POST', route('login'), $datos)->assertSessionHasErrors('usuario');
        $this->dispositivo('POST', route('usuarios.estado'), ['usuario' => $cuenta->usuario, 'activo' => true], $administracion)->assertRedirect();
        $this->dispositivo('GET', route('cuenta'), [], $nueva)->assertRedirect(route('login'));
        $this->dispositivo('POST', route('login'), $datos)->assertRedirect(route('inicio'));
    }

    public function test_duracion_ajustable_en_archivos_y_recordarme_desactivado(): void
    {
        $this->usarSesionesPorArchivo();
        $cuenta = $this->cuenta('recepcion');
        Ajustes::updateOrCreate(['id' => 1], ['duracion_sesion' => 15, 'recordarme' => false]);
        $this->get(route('login'))->assertDontSee('Recordarme');
        $sesion = $this->dispositivo('POST', route('login'), [
            'usuario' => $cuenta->usuario, 'password' => 'clave-anterior', 'remember' => 1,
        ])->assertRedirect(route('inicio'));
        $this->assertNull($sesion->getCookie(Auth::getRecallerName()));
        $this->travel(16)->minutes();
        $this->dispositivo('GET', route('cuenta'), [], $sesion)->assertRedirect(route('login'));
    }

    public function test_las_sesiones_en_base_de_datos_guardan_el_usuario_textual(): void
    {
        config(['session.driver' => 'database']);
        $cuenta = $this->cuenta('recepcion');
        $this->dispositivo('POST', route('login'), ['usuario' => $cuenta->usuario, 'password' => 'clave-anterior'])
            ->assertRedirect(route('inicio'));
        $this->assertDatabaseHas('sessions', ['user_id' => 'recepcion']);
    }

    public function test_cerrar_sesion_y_cambiar_contrasena_requieren_token_csrf(): void
    {
        $this->app->bind(ValidateCsrfToken::class, CsrfActivoEnPruebas::class);
        $cuenta = $this->cuenta('recepcion');
        $this->actingAs($cuenta);
        $this->post(route('logout'))->assertStatus(419);
        $this->post(route('password.change'))->assertStatus(419);

        $token = Str::random(40);
        $this->withSession(['_token' => $token])->post(route('password.change'), [
            '_token' => $token,
            'current_password' => 'incorrecta',
            'new_password' => 'clave-permanente',
            'new_password_confirmation' => 'clave-permanente',
        ])->assertSessionHasErrors('current_password');
        $this->withSession(['_token' => $token])->post(route('logout'), ['_token' => $token])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inicio_de_sesion_limita_los_intentos(): void
    {
        $datos = ['usuario' => 'cuenta-ejemplo', 'password' => 'clave-incorrecta'];
        for ($intento = 0; $intento < 5; $intento++) {
            $this->post(route('login'), $datos)->assertSessionHasErrors('usuario');
        }

        $this->post(route('login'), $datos)->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->post(route('login'), $datos)->assertSessionHasErrors('usuario');
    }

    /** Pide el cambio, abre el enlace recibido y devuelve la página de la cuenta. */
    private function confirmarCorreo(Usuario $cuenta, string $correo): TestResponse
    {
        config(['auth.recuperacion_correo' => true]);
        Notification::fake();
        $this->actingAs($cuenta)->withSession([AccesoCuenta::VERSION => $cuenta->fresh()->version_sesion])
            ->post(route('correo.solicitar'), ['email' => $correo, 'current_password' => 'clave-anterior'])->assertSessionHasNoErrors();
        $url = null;
        Notification::assertSentOnDemand(ConfirmarCorreo::class, function ($notificacion) use (&$url): bool {
            $url = $notificacion->url;

            return true;
        });
        $this->get($url)->assertRedirect(route('cuenta'));

        // Cada petición real vuelve a leer la cuenta; en la prueba hay que hacerlo a mano.
        return $this->actingAs($cuenta->fresh())->get(route('cuenta'))->assertOk();
    }

    private function cuentaConCorreo(): Usuario
    {
        config(['auth.recuperacion_correo' => true]);
        Notification::fake();
        $cuenta = $this->cuenta('jefa', 'admin');
        $cuenta->forceFill(['email' => 'jefa@example.test', 'email_verified_at' => now()])->save();

        return $cuenta;
    }

    private function cuenta(string $usuario, string $tipo = 'coordinador'): Usuario
    {
        return Usuario::create([
            'usuario' => $usuario, 'nombre' => ucfirst($usuario), 'tipo_usuario' => $tipo, 'password' => 'clave-anterior',
        ]);
    }

    private function usarSesionesPorArchivo(): void
    {
        $this->directorioSesiones = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sistema-asistencia-'.Str::uuid();
        mkdir($this->directorioSesiones);
        config(['session.driver' => 'file', 'session.files' => $this->directorioSesiones, 'session.lottery' => [0, 100]]);
    }

    private function dispositivo(
        string $metodo, string $ruta, array $datos = [], ?TestResponse $origen = null, array $cookies = [], bool $json = false
    ): TestResponse {
        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
        $sesion = config('session.cookie');
        if ($origen) {
            $cookies[$sesion] = $origen->getCookie($sesion, false)->getValue();
        }

        return $this->call($metodo, $ruta, $datos, $cookies, server: $json ? ['HTTP_ACCEPT' => 'application/json'] : []);
    }
}

class CsrfActivoEnPruebas extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
