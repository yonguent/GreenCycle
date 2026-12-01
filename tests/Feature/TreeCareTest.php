<?php

namespace Tests\Feature;

use App\Models\Tree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TreeCareTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuidado_exitoso(): void
    {
        $user = User::factory()->create();
        
        $tree = Tree::forceCreate([
            'user_id'  => $user->id,
            'name'     => 'Roble',
            'health'   => 50,
            'level'    => 0,
            'progress' => 0,
            'status'   => 'ACTIVE'
        ]);
        
        Sanctum::actingAs($user);

        $response = $this->postJson("/api/trees/{$tree->id}/care");

        $response->assertOk()
            ->assertJsonPath('message', 'Cuidado aplicado con éxito')
            ->assertJsonStructure([
                'message',
                'tree' => ['id', 'level', 'health', 'progress', 'status', 'next_care_at'],
            ]);

        $tree->refresh();
        $this->assertSame(1, $tree->progress);
        $this->assertSame(70, $tree->health);
        $this->assertNotNull($tree->next_care_at);
        $this->assertNotNull($tree->last_cared_at);
    }



    public function test_bloqueo_por_cooldown(): void
    {
        $user = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id'  => $user->id,
            'name'     => 'Roble',
            'health'   => 50,
            'level'    => 0,
            'progress' => 0,
            'status'   => 'ACTIVE'
        ]);
        Sanctum::actingAs($user);

        $this->postJson("/api/trees/{$tree->id}/care")->assertOk();

        $this->postJson("/api/trees/{$tree->id}/care")
            ->assertStatus(409)
            ->assertJsonStructure(['error', 'next_care_at']);

        $this->assertSame(1, $tree->fresh()->progress);
    }



    public function test_ascenso_de_nivel(): void
    {
        $user = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id'  => $user->id,
            'name'     => 'Roble',
            'health'   => 50,
            'level'    => 0,
            'progress' => 0,
            'status'   => 'ACTIVE'
        ]);        
        Sanctum::actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/trees/{$tree->id}/care")->assertOk();

            Tree::whereKey($tree->id)->update(['next_care_at' => null]);
        }

        $tree->refresh();
        $this->assertSame(1, $tree->level);
        $this->assertSame(0, $tree->progress);
    }



    public function test_evolucion_estado_mature(): void
    {
        $user = User::factory()->create();

        $tree = Tree::forceCreate([
            'user_id'  => $user->id,
            'name'     => 'Roble',
            'health'   => 50,
            'level'    => 9,
            'progress' => 4,
            'status'   => 'ACTIVE'
        ]);
        Sanctum::actingAs($user);

        $this->postJson("/api/trees/{$tree->id}/care")
            ->assertOk()
            ->assertJsonPath('tree.status', 'MATURE');

        $tree->refresh();
        $this->assertSame(10, $tree->level);
        $this->assertSame('MATURE', $tree->status);
    }
    


    public function test_bloqueo_cuidado_arbol_ajeno(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id'  => $owner->id,
            'name'     => 'Roble',
            'health'   => 50,
            'level'    => 0,
            'progress' => 0,
            'status'   => 'ACTIVE'
        ]); 
        Sanctum::actingAs($intruder);

        $this->postJson("/api/trees/{$tree->id}/care")->assertForbidden();

        $this->assertSame(0, $tree->fresh()->progress);
    }



        public function test_index_listar_solo_los_arboles_del_usuario(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $mine = Tree::forceCreate([
            'user_id' => $user->id,
            'name'    => 'Mio',
        ]);
        Tree::forceCreate([
            'user_id' => $other->id,
            'name'    => 'Ajeno',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/trees')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }



    public function test_bloquear_vista_de_arbol_ajeno(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id' => $owner->id,
            'name'    => 'Roble',
        ]);
        Sanctum::actingAs($intruder);

        $this->getJson("/api/trees/{$tree->id}")->assertForbidden();
    }



    public function test_no_se_puede_borrar_el_arbol_de_otro_usuario(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id' => $owner->id,
            'name'    => 'Roble',
        ]);
        Sanctum::actingAs($intruder);

        $this->deleteJson("/api/trees/{$tree->id}")->assertForbidden();

        $this->assertDatabaseHas('trees', ['id' => $tree->id]);
    }



    public function test_la_salud_no_supera_100(): void
    {
        $user = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id' => $user->id,
            'name'    => 'Roble',
            'health'  => 90,
        ]);
        Sanctum::actingAs($user);

        $this->postJson("/api/trees/{$tree->id}/care")
            ->assertOk()
            ->assertJsonPath('tree.health', 100);
    }



    public function test_cooldown_no_modifica_ningun_dato(): void
    {
        $user = User::factory()->create();
        $tree = Tree::forceCreate([
            'user_id' => $user->id,
            'name'    => 'Roble',
        ]);
        Sanctum::actingAs($user);

        $this->postJson("/api/trees/{$tree->id}/care")->assertOk();
        $antes = $tree->fresh()->toArray();

        $this->postJson("/api/trees/{$tree->id}/care")->assertStatus(409);

        $this->assertSame($antes, $tree->fresh()->toArray());
    }

    public function test_arbol_muerto_o_maduro_no_recibe_mas_cuidados(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        foreach (['DEAD', 'MATURE'] as $status) {
            $tree = Tree::forceCreate([
                'user_id' => $user->id,
                'name'    => 'Roble',
                'level'   => 10,
                'status'  => $status,
            ]);
            $antes = $tree->fresh()->toArray();

            $this->postJson("/api/trees/{$tree->id}/care")
                ->assertStatus(409)
                ->assertJsonStructure(['error']);

            $this->assertSame($antes, $tree->fresh()->toArray());
        }
    }

    
    
    public function test_al_plantar_un_arbol_se_devuelven_los_valores_por_defecto(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/trees', ['name' => 'Roble'])
            ->assertCreated()
            ->assertJsonPath('data.level', 1)
            ->assertJsonPath('data.health', 100)
            ->assertJsonPath('data.progress', 0)
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.next_care_at', null);
    }



    public function test_peticion_sin_token_devuelve_401_aunque_no_pida_json(): void
    {
        $this->get('/api/trees')->assertUnauthorized();
    }

}










    
