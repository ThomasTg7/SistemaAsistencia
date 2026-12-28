<?php

namespace Tests\Feature;

use App\Models\Ajustes;
use App\Models\Usuario;
use App\Notifications\ConfirmarCorreo;
use App\Notifications\RecuperarClave;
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
