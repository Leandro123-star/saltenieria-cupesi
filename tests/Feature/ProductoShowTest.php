<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductoShowTest extends TestCase
{
    public function test_index_enlaza_ver_detalle_y_editar_de_cada_producto(): void
    {
        $sucursal = $this->createSucursal();
        $categoria = $this->createCategoria();
        $a = $this->createProducto($categoria, ['nombre' => 'Salteña de pollo']);
        $b = $this->createProducto($categoria, ['nombre' => 'Salteña de queso']);
        $usuario = $this->createUsuario(['gestionar_productos'], [$sucursal]);

        $this->actingAs($usuario)
            ->get('/productos')
            ->assertOk()
            ->assertSee(route('productos.show', $a), false)
            ->assertSee(route('productos.show', $b), false)
            ->assertSee(route('productos.edit', $a), false)
            ->assertSee(route('productos.edit', $b), false);

        $this->assertStringEndsWith('/productos/'.$a->getKey().'/show', route('productos.show', $a));
    }

    public function test_ver_detalle_muestra_el_producto_seleccionado(): void
    {
        $sucursal = $this->createSucursal('Sucursal Centro');
        $categoria = $this->createCategoria();
        $a = $this->createProducto($categoria, ['nombre' => 'Salteña de pollo', 'precio' => '12.50']);
        $b = $this->createProducto($categoria, ['nombre' => 'Salteña de queso', 'precio' => '9.00']);
        $sucursal->productos()->attach($a, ['stock_actual' => 37, 'stock_minimo' => 5]);
        $sucursal->productos()->attach($b, ['stock_actual' => 81, 'stock_minimo' => 5]);
        $usuario = $this->createUsuario(['gestionar_productos'], [$sucursal]);

        $this->actingAs($usuario)
            ->get('/productos/'.$a->getKey().'/show')
            ->assertOk()
            ->assertViewIs('productos.show')
            ->assertSee('Salteña de pollo')
            ->assertSee('Bs 12,50')
            ->assertSee('37')
            ->assertDontSee('Salteña de queso')
            ->assertSee(route('productos.edit', $a), false);

        $this->actingAs($usuario)
            ->get('/productos/'.$b->getKey().'/show')
            ->assertOk()
            ->assertSee('Salteña de queso')
            ->assertSee('Bs 9,00')
            ->assertSee('81')
            ->assertDontSee('Salteña de pollo');
    }

    public function test_editar_sigue_funcionando(): void
    {
        $sucursal = $this->createSucursal();
        $producto = $this->createProducto($this->createCategoria());
        $usuario = $this->createUsuario(['gestionar_productos'], [$sucursal]);

        $this->actingAs($usuario)
            ->get('/productos/'.$producto->getKey().'/edit')
            ->assertOk()
            ->assertViewIs('productos.form');
    }

    public function test_usuario_sin_permiso_no_puede_ver_detalle(): void
    {
        $sucursal = $this->createSucursal();
        $producto = $this->createProducto($this->createCategoria());
        $usuario = $this->createUsuario(['registrar_ventas'], [$sucursal]);

        $this->actingAs($usuario)
            ->get('/productos/'.$producto->getKey().'/show')
            ->assertForbidden();
    }
}
