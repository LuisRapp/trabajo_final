<?php

namespace App\Http\Livewire;

use App\Services\MaquinariaService;
use Livewire\Component;
use Livewire\WithPagination;

class Maquinarias extends Component
{
    use WithPagination;

    public $maquinaria_id;

    public $id_tipo_maquinaria;

    public $modelo;

    public $estado;

    public $es_alquilada = 0;

    public $fecha_inicio_actividades;

    public $umbral_toneladas;

    public $busqueda = '';

    public $tipos;

    public $tab_activo = 'listado';

    protected MaquinariaService $servicio;

    public function boot(): void
    {
        $this->servicio = app(MaquinariaService::class);
    }

    protected function rules(): array
    {
        return $this->servicio->reglas();
    }

    protected $messages = [
        'id_tipo_maquinaria.required' => 'Debe seleccionar un tipo de maquinaria.',
        'modelo.required' => 'El modelo es obligatorio.',
        'modelo.min' => 'El modelo debe tener al menos 2 caracteres.',
        'estado.required' => 'El estado es obligatorio.',
        'es_alquilada.required' => 'Debe indicar si es alquilada.',
        'fecha_inicio_actividades.required' => 'La fecha de inicio es obligatoria.',
        'umbral_toneladas.numeric' => 'El umbral debe ser un número.',
        'umbral_toneladas.min' => 'El umbral debe ser mayor o igual a 0.',
    ];

    public function mount()
    {
        $this->tipos = $this->servicio->listarTipos();
    }

    public function render()
    {
        return view('livewire.maquinarias', [
            'maquinarias' => $this->servicio->listar($this->busqueda),
        ]);
    }

    public function updatedBusqueda()
    {
        $this->resetPage();
    }

    public function nuevo(): void
    {
        $this->resetCampos();
        $this->resetValidation();
        $this->tab_activo = 'nuevo';
    }

    public function cerrarPanel(): void
    {
        $this->tab_activo = 'listado';
        $this->resetCampos();
        $this->resetValidation();
    }

    public function guardar()
    {
        $this->authorize($this->maquinaria_id ? 'editar-maquinarias' : 'crear-maquinarias');
        $this->validate();

        $this->servicio->crearOActualizar($this->maquinaria_id, [
            'id_tipo_maquinaria' => $this->id_tipo_maquinaria,
            'modelo' => $this->modelo,
            'estado' => $this->estado,
            'es_alquilada' => $this->es_alquilada,
            'fecha_inicio_actividades' => $this->fecha_inicio_actividades,
            'umbral_toneladas' => $this->umbral_toneladas,
        ]);

        session()->flash('message', $this->maquinaria_id ? 'Maquinaria actualizada correctamente.' : 'Maquinaria creada correctamente.');
        $this->tab_activo = 'listado';
        $this->resetCampos();
        $this->dispatch('maquinariaGuardada');
    }

    public function editar($id)
    {
        $this->authorize('editar-maquinarias');
        $this->tab_activo = 'nuevo';
        $maquinaria = $this->servicio->obtener($id);
        $this->maquinaria_id = $maquinaria->id_maquinaria;
        $this->id_tipo_maquinaria = $maquinaria->id_tipo_maquinaria;
        $this->modelo = $maquinaria->modelo;
        $this->estado = $maquinaria->estado;
        $this->es_alquilada = $maquinaria->es_alquilada;
        $this->fecha_inicio_actividades = $maquinaria->fecha_inicio_actividades;
        $this->umbral_toneladas = $maquinaria->umbral_toneladas;
    }

    public function eliminar($id)
    {
        $this->authorize('eliminar-maquinarias');
        $this->servicio->eliminar($id);
        session()->flash('message', 'Maquinaria eliminada correctamente.');
    }

    public function resetCampos()
    {
        $this->reset(['maquinaria_id', 'id_tipo_maquinaria', 'modelo', 'estado', 'es_alquilada', 'fecha_inicio_actividades', 'umbral_toneladas']);

        // El select muestra "No" por defecto: el valor tiene que reflejarlo,
        // si queda en null el required falla sin que el usuario lo vea.
        $this->es_alquilada = 0;
    }
}
