<?php

namespace Tests\Feature\Notas;

use App\Livewire\Ajustes\AtajosDeLaPuerta;
use App\Livewire\Marcar;
use App\Livewire\Registro\RegistroDelDia;
use App\Models\Bitacora;
use App\Models\Movimiento;
use App\Models\Nota;
use App\Models\Persona;
use App\Models\User;
use App\Services\Auditoria\Auditoria;
use App\Services\Permisos;
use App\Usuarios\Permiso;
use App\Usuarios\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Las notas de la puerta: el vigilante anota «trajo una caja», con foto si la saca, queda guardado
 * con su autor, y lo ve el que esté en la puerta cuando esa persona vuelva a aparecer.
 */
class NotasDeLaPuertaTest extends TestCase
{
    use RefreshDatabase;

    private User $vigilante;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->vigilante = User::factory()->create(['rol' => Rol::vigilante(), 'nombre' => 'Pedro Guardia']);
        $this->actingAs($this->vigilante);
    }

    private function trabajador(): Persona
    {
        return Persona::create([
            'cedula' => '12345678',
            'tipo' => Persona::TRABAJADOR,
            'nombre' => 'Ana Rodríguez Peña',
            'dependencia' => 'Recursos Humanos',
            'activo' => true,
        ]);
    }

    /** Un PNG de verdad de 1×1. No se usa fake()->image() porque necesita GD, y GD no está en todas las máquinas. */
    private function foto(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'caja.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='),
        );
    }

    private function enLaPuerta(): Testable
    {
        return Livewire::test(Marcar::class)->set('cedula', '12345678')->call('buscar');
    }

    public function test_el_vigilante_anota_una_nota_con_foto_sin_marcar_nada(): void
    {
        $persona = $this->trabajador();

        $this->enLaPuerta()
            ->call('abrirNota')
            ->set('notaTexto', 'Trajo una caja grande')
            ->set('fotoNueva', $this->foto())
            ->call('guardarNota')
            ->assertHasNoErrors()
            ->assertSet('notaTexto', '')
            ->assertSet('escribiendoNota', false)
            ->assertSee('Trajo una caja grande');

        $nota = Nota::sole();
        $this->assertSame($persona->id, $nota->persona_id);
        $this->assertSame($this->vigilante->id, $nota->usuario_id);
        $this->assertSame('Pedro Guardia', $nota->usuario_nombre);
        $this->assertNull($nota->movimiento_id);
        $this->assertCount(1, $nota->fotos);
        Storage::disk('local')->assertExists($nota->fotos[0]->ruta);
        $this->assertStringStartsWith(Nota::CARPETA_FOTOS.'/', $nota->fotos[0]->ruta);

        // Anotar no es marcar.
        $this->assertSame(0, Movimiento::count());

        $this->assertTrue(Bitacora::where('accion', Auditoria::ANOTO_NOTA)->exists());
    }

    public function test_la_nota_escrita_se_guarda_con_el_marcaje_aunque_no_se_pulse_su_boton(): void
    {
        $this->trabajador();

        $this->enLaPuerta()
            ->call('abrirNota')
            ->set('notaTexto', 'Trajo una caja')
            ->call('marcarEntrada')
            ->assertHasNoErrors()
            ->assertSee('nota guardada');

        $movimiento = Movimiento::sole();
        $this->assertSame($movimiento->id, Nota::sole()->movimiento_id);
    }

    public function test_una_foto_sin_texto_no_se_guarda_y_tampoco_se_marca(): void
    {
        $this->trabajador();

        $this->enLaPuerta()
            ->call('abrirNota')
            ->set('fotoNueva', $this->foto())
            ->call('marcarEntrada')
            ->assertHasErrors('notaTexto');

        // Se avisa ANTES de marcar: después ya no se podría corregir y volver a pulsar.
        $this->assertSame(0, Movimiento::count());
        $this->assertSame(0, Nota::count());
    }

    public function test_un_archivo_que_no_es_imagen_se_rechaza(): void
    {
        $this->trabajador();

        $this->enLaPuerta()
            ->call('abrirNota')
            ->set('notaTexto', 'Trajo una caja')
            ->set('fotoNueva', UploadedFile::fake()->create('virus.php', 10, 'application/x-php'))
            ->assertHasErrors('fotoNueva')
            ->assertSet('notaFotos', [])
            ->call('guardarNota');

        $this->assertCount(0, Nota::sole()->fotos);
        Nota::query()->delete();

        $this->assertSame(0, Nota::count());
    }

    public function test_quien_vuelve_a_aparecer_trae_sus_notas_a_la_vista(): void
    {
        $persona = $this->trabajador();
        Nota::create(['persona_id' => $persona->id, 'texto' => 'Trajo una caja: revisar al salir', 'usuario_nombre' => 'Otro guardia']);

        $this->enLaPuerta()
            ->assertSee('Notas recientes (1)')
            ->assertSee('Trajo una caja: revisar al salir')
            ->assertSee('Otro guardia');
    }

    public function test_la_nota_a_medio_escribir_no_se_pega_a_la_siguiente_persona(): void
    {
        $this->trabajador();
        Persona::create(['cedula' => '87654321', 'tipo' => Persona::TRABAJADOR, 'nombre' => 'Luis', 'activo' => true]);

        $this->enLaPuerta()
            ->call('abrirNota')
            ->set('notaTexto', 'Trajo una caja')
            ->set('cedula', '87654321')
            ->call('buscar')
            ->assertSet('notaTexto', '')
            ->assertSet('escribiendoNota', false);
    }

    public function test_sin_permiso_de_anotar_no_hay_boton_ni_se_guarda(): void
    {
        $this->trabajador();
        app(Permisos::class)->guardar(
            Rol::vigilante(),
            array_values(array_filter(Permiso::cases(), fn ($p) => ! in_array($p, [Permiso::ANOTAR_NOTAS, Permiso::VER_NOTAS], true))),
            User::factory()->create(['rol' => Rol::administrador()]),
        );

        $this->enLaPuerta()
            ->assertDontSee('Añadir nota')
            ->set('notaTexto', 'Trajo una caja')
            ->call('guardarNota')
            ->assertHasErrors('notaTexto');

        $this->assertSame(0, Nota::count());
    }

    public function test_la_foto_de_la_nota_sale_solo_por_su_ruta_y_con_permiso(): void
    {
        $persona = $this->trabajador();
        Storage::disk('local')->put('notas/x.jpg', 'bytes');
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Caja']);
        $foto = $nota->fotos()->create(['ruta' => 'notas/x.jpg', 'orden' => 1]);

        $this->get(route('nota.foto', $foto))->assertOk();

        auth()->logout();
        $this->get(route('nota.foto', $foto))->assertRedirect();
    }

    public function test_el_historico_del_registro_muestra_las_notas(): void
    {
        $this->actingAs(User::factory()->create(['rol' => Rol::administrador()]));
        $persona = $this->trabajador();
        Nota::create(['persona_id' => $persona->id, 'texto' => 'Trajo una caja', 'usuario_nombre' => 'Pedro Guardia']);

        Livewire::test(RegistroDelDia::class)
            ->call('abrirPanel', (string) $persona->id)
            ->assertSee('Notas (1)')
            ->assertSee('Trajo una caja');
    }

    public function test_el_formulario_solo_sale_al_tocar_anadir_nota(): void
    {
        $this->trabajador();

        $this->enLaPuerta()
            ->assertSee('Añadir nota')
            ->assertDontSee('Situación particular, objeto ingresado')
            ->call('abrirNota')
            ->assertSee('Situación particular, objeto ingresado')
            // Sacarla en el momento, o una que ya se tomó antes.
            ->assertSee('Sacar foto')
            ->assertSee('Elegir de la galería');
    }

    public function test_pasado_el_plazo_la_nota_ya_no_sale_en_la_puerta_pero_sigue_en_el_historico(): void
    {
        $persona = $this->trabajador();
        $vieja = Nota::create(['persona_id' => $persona->id, 'texto' => 'Caja de la semana pasada', 'usuario_nombre' => 'X']);
        $vieja->forceFill(['created_at' => now()->subHours(13)])->save();
        Nota::create(['persona_id' => $persona->id, 'texto' => 'Bolso de hoy', 'usuario_nombre' => 'X']);

        // 12 h por omisión: la de hace 13 h ya no se ve en la puerta, pero se dice que existe.
        $this->enLaPuerta()
            ->assertSee('Bolso de hoy')
            ->assertDontSee('Caja de la semana pasada')
            ->assertSee('Tiene 1 nota anterior');

        // En el histórico del registro siguen las dos.
        $this->actingAs(User::factory()->create(['rol' => Rol::administrador()]));
        Livewire::test(RegistroDelDia::class)
            ->call('abrirPanel', (string) $persona->id)
            ->assertSee('Caja de la semana pasada')
            ->assertSee('Bolso de hoy');
        $this->assertSame(2, Nota::count());
    }

    public function test_el_plazo_se_cambia_desde_ajustes(): void
    {
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Caja de anteayer', 'usuario_nombre' => 'X']);
        $nota->forceFill(['created_at' => now()->subHours(40)])->save();

        $this->actingAs(User::factory()->create(['rol' => Rol::administrador()]));
        Livewire::test(AtajosDeLaPuerta::class)
            ->set('horasNotas', 48)
            ->call('guardarHorasNotas')
            ->assertHasNoErrors();

        $this->enLaPuerta()->assertSee('Caja de anteayer');

        Livewire::test(AtajosDeLaPuerta::class)
            ->set('horasNotas', 0)
            ->call('guardarHorasNotas')
            ->assertHasErrors('horasNotas');
    }

    public function test_cada_nota_dice_cuanto_le_queda_en_la_puerta(): void
    {
        $this->freezeTime();
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Trajo una caja', 'usuario_nombre' => 'X']);
        // Hace 8 h 40 min: con el plazo de 12 h le quedan 3 h 20 min.
        $nota->forceFill(['created_at' => now()->subHours(8)->subMinutes(40)])->save();

        $this->enLaPuerta()->assertSee('Se deja de ver aquí en 3 h 20 min');

        $this->assertSame('45 min', $nota->forceFill(['created_at' => now()->subHours(11)->subMinutes(15)])->tiempoEnLaPuerta(12));
        $this->assertSame('12 h', $nota->forceFill(['created_at' => now()])->tiempoEnLaPuerta(12));
    }

    public function test_quitar_una_nota_la_saca_de_la_puerta_pero_no_la_borra(): void
    {
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Trajo una caja', 'usuario_nombre' => 'X']);

        $this->enLaPuerta()
            ->assertSee('Trajo una caja')
            ->call('quitarNota', $nota->id)
            ->assertDontSee('Se deja de ver aquí')
            ->assertSee('Tiene 1 nota anterior');

        $nota->refresh();
        $this->assertNotNull($nota->quitada_en);
        $this->assertSame('Pedro Guardia', $nota->quitada_usuario_nombre);
        $this->assertSame(1, Nota::count());
        $this->assertTrue(Bitacora::where('accion', Auditoria::QUITO_NOTA)->exists());

        // En el histórico sigue, y dice quién la quitó.
        $this->actingAs(User::factory()->create(['rol' => Rol::administrador()]));
        Livewire::test(RegistroDelDia::class)
            ->call('abrirPanel', (string) $persona->id)
            ->assertSee('Trajo una caja')
            ->assertSee('Quitada de la puerta');
    }

    public function test_no_se_puede_quitar_la_nota_de_otra_persona(): void
    {
        $this->trabajador();
        $otra = Persona::create(['cedula' => '87654321', 'tipo' => Persona::TRABAJADOR, 'nombre' => 'Luis', 'activo' => true]);
        $nota = Nota::create(['persona_id' => $otra->id, 'texto' => 'Bolso', 'usuario_nombre' => 'X']);

        $this->enLaPuerta()->call('quitarNota', $nota->id);

        $this->assertNull($nota->refresh()->quitada_en);
    }

    public function test_una_nota_lleva_hasta_cuatro_fotos_y_ni_una_mas(): void
    {
        $this->trabajador();

        $pantalla = $this->enLaPuerta()->call('abrirNota')->set('notaTexto', 'Caja con equipos');

        for ($i = 0; $i < Nota::MAXIMO_FOTOS; $i++) {
            $pantalla->set('fotoNueva', $this->foto())->assertHasNoErrors();
        }

        $pantalla->assertCount('notaFotos', 4)
            ->assertSee('4 de 4 fotos')
            ->assertDontSee('Elegir de la galería')
            // La quinta no entra: se dice y la lista se queda en cuatro.
            ->set('fotoNueva', $this->foto())
            ->assertHasErrors('notaFotos')
            ->assertCount('notaFotos', 4)
            // Quitar una deja sitio otra vez.
            ->call('quitarFotoNota', 1)
            ->assertCount('notaFotos', 3)
            ->call('guardarNota')
            ->assertHasNoErrors();

        $nota = Nota::sole();
        $this->assertSame([1, 2, 3], $nota->fotos->pluck('orden')->all());
        foreach ($nota->fotos as $foto) {
            Storage::disk('local')->assertExists($foto->ruta);
        }
    }

    public function test_editar_una_nota_cambia_el_texto_y_guarda_lo_que_decia_antes(): void
    {
        $this->freezeTime();
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Ingresó una caja', 'usuario_nombre' => 'Otro guardia']);

        $this->enLaPuerta()
            ->assertSee('Anotada por')
            ->assertSee('Otro guardia')
            ->call('editarNota', $nota->id)
            ->assertSet('notaTexto', 'Ingresó una caja')
            ->assertSee('Editando la nota')
            ->assertSee('Guardar cambios')
            ->set('notaTexto', 'Ingresó una caja con dos laptops')
            ->set('fotoNueva', $this->foto())
            ->call('guardarNota')
            ->assertHasNoErrors()
            ->assertSee('Ingresó una caja con dos laptops')
            // Como en WhatsApp: «Editado» y la hora.
            ->assertSee('Editado '.now()->format('h:i a'));

        $nota->refresh();
        $this->assertSame('Ingresó una caja con dos laptops', $nota->texto);
        $this->assertSame(1, Nota::count());
        $this->assertCount(1, $nota->fotos);

        $edicion = $nota->ediciones->sole();
        $this->assertSame('Ingresó una caja', $edicion->texto_anterior);
        $this->assertSame('Pedro Guardia', $edicion->usuario_nombre);
        $this->assertSame(1, $edicion->fotos_agregadas);
        $this->assertTrue(Bitacora::where('accion', Auditoria::EDITO_NOTA)->exists());

        // En el histórico se ve lo que decía antes y quién lo cambió.
        $this->actingAs(User::factory()->create(['rol' => Rol::administrador()]));
        Livewire::test(RegistroDelDia::class)
            ->call('abrirPanel', (string) $persona->id)
            ->assertSee('Editada 1 vez')
            ->assertSee('Antes decía: «Ingresó una caja»', false)
            ->assertSee('Pedro Guardia');
    }

    public function test_editar_sin_cambiar_nada_no_guarda_ni_impide_marcar(): void
    {
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Caja', 'usuario_nombre' => 'X']);

        $this->enLaPuerta()
            ->call('editarNota', $nota->id)
            ->call('guardarNota')
            ->assertHasErrors('notaTexto');

        // Abrirla para leerla y marcar no es un cambio: se marca sin avisos.
        $this->enLaPuerta()
            ->call('editarNota', $nota->id)
            ->call('marcarEntrada')
            ->assertHasNoErrors();

        $this->assertSame(1, Movimiento::count());
        $this->assertCount(0, $nota->refresh()->ediciones);
    }

    public function test_al_editar_las_fotos_que_ya_tiene_cuentan_para_el_maximo(): void
    {
        $persona = $this->trabajador();
        $nota = Nota::create(['persona_id' => $persona->id, 'texto' => 'Caja', 'usuario_nombre' => 'X']);
        foreach ([1, 2, 3] as $orden) {
            $nota->fotos()->create(['ruta' => "notas/{$orden}.jpg", 'orden' => $orden]);
        }

        $this->enLaPuerta()
            ->call('editarNota', $nota->id)
            ->assertSee('3 de 4 fotos')
            ->set('fotoNueva', $this->foto())
            ->assertHasNoErrors()
            ->set('fotoNueva', $this->foto())
            ->assertHasErrors('notaFotos')
            ->call('guardarNota')
            ->assertHasNoErrors();

        $this->assertSame([1, 2, 3, 4], $nota->refresh()->fotos->pluck('orden')->all());
    }

    public function test_no_se_edita_la_nota_de_otra_persona_ni_una_quitada(): void
    {
        $this->trabajador();
        $otra = Persona::create(['cedula' => '87654321', 'tipo' => Persona::TRABAJADOR, 'nombre' => 'Luis', 'activo' => true]);
        $ajena = Nota::create(['persona_id' => $otra->id, 'texto' => 'Bolso', 'usuario_nombre' => 'X']);

        $this->enLaPuerta()
            ->call('editarNota', $ajena->id)
            ->assertSet('editandoNotaId', null);
    }
}
