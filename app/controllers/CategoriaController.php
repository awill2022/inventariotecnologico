<?php
/**
 * Catálogo de categorías de equipo.
 */
final class CategoriaController extends CatalogoController
{
    protected function modelo(): Catalogo
    {
        return new Categoria();
    }

    protected function def(): array
    {
        return [
            'ruta'        => '/categorias',
            'entidad'     => 'categorias',
            'titulo'      => 'Categorías',
            'descripcion' => 'Clases de equipo.',
            'singular'    => 'categoría',
            'nuevo'       => 'Nueva categoría',
            'buscar'      => 'Buscar por nombre o prefijo',
            'vacio'       => 'Todavía no hay categorías registradas.',
            'columnas'    => [
                ['clave' => 'nombre',      'titulo' => 'Nombre'],
                ['clave' => 'prefijo',     'titulo' => 'Prefijo'],
                ['clave' => 'vida_util_anios', 'titulo' => 'Vida útil', 'formato' => 'anios'],
                ['clave' => 'descripcion', 'titulo' => 'Descripción'],
                ['clave' => 'equipos',     'titulo' => 'Equipos', 'numero' => true],
            ],
        ];
    }

    protected function campos(?int $id): array
    {
        return [
            ['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'tipo' => 'text', 'requerido' => true, 'min' => 3, 'max' => 100,
             'placeholder' => 'Portátiles'],
            ['nombre' => 'prefijo', 'etiqueta' => 'Prefijo del código', 'tipo' => 'text', 'requerido' => true,
             'min' => 2, 'max' => 6, 'formato' => 'prefijo', 'autocomplete' => 'off',
             'ayuda' => 'Define el código de los equipos: EQ-NB-0001.'],
            ['nombre' => 'vida_util_anios', 'etiqueta' => 'Vida útil (años)', 'tipo' => 'entero', 'requerido' => true,
             'min_valor' => 1, 'max_valor' => 30,
             'ayuda' => 'Años de uso esperados. «Seminuevo» hasta la mitad; «Por renovar» al cumplirla.'],
            ['nombre' => 'descripcion', 'etiqueta' => 'Descripción', 'tipo' => 'textarea', 'max' => 255],
        ];
    }

    protected function valoresIniciales(): array
    {
        return ['vida_util_anios' => 5];
    }

    protected function validarExtra(array $datos, ?int $id): array
    {
        $errores = [];
        if ($datos['nombre'] !== null && $this->modelo()->existe(['nombre' => $datos['nombre']], $id)) {
            $errores['nombre'] = 'Ya existe una categoría con ese nombre.';
        }
        if ($datos['prefijo'] !== null && $this->modelo()->existe(['prefijo' => $datos['prefijo']], $id)) {
            $errores['prefijo'] = 'Otra categoría ya usa ese prefijo.';
        }
        return $errores;
    }
}
