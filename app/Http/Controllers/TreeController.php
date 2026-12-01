<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\Api\V1\StoreRequest;
use App\Http\Requests\Api\V1\UpdateRequest;
use App\Http\Resources\TreeResource;
use App\Models\Tree;

class TreeController extends Controller
{
    // Solo los árboles del usuario autenticado
    public function index(Request $request)
    {
        $trees = $request->user()->trees()->latest()->paginate(15);

        return TreeResource::collection($trees);
    }



    public function store(StoreRequest $request)
    {
        $tree = $request->user()->trees()->create($request->validated());

        //Relee el arbol para traer los valores por defecto
        $tree->refresh();

        return (new TreeResource($tree))
        ->response()
        ->setStatusCode(201);
    }



    public function show(Tree $tree)
    {
        $this->authorize('view', $tree);

        return new TreeResource($tree);
    }



    public function update(UpdateRequest $request, Tree $tree)
    {
        $this->authorize('update', $tree);
        $tree->update($request->validated());

        return new TreeResource($tree);
    }



    public function destroy(Tree $tree)
    {
        $this->authorize('delete', $tree);
        $tree->delete();

        return response()->noContent();
    }



    public function care(Request $request, Tree $tree)
    {
        // Solo el dueño del árbol puede cuidarlo, si no, la Policy responde 403
        $this->authorize('care', $tree);

        return DB::transaction(function () use ($tree) {

            $tree = Tree::whereKey($tree->id)->lockForUpdate()->firstOrFail();

            //El arbol en estado DEAD o MATURE ya no recibe cuidados
            if (in_array($tree->status, ['DEAD', 'MATURE'])) {
                return response()->json([
                    'error' => "El árbol está en estado {$tree->status} y no puede recibir más cuidados.",
                ], 409);
            }

            //Cooldown
            if ($tree->next_care_at && now()->lt($tree->next_care_at)) {
                return response()->json([
                    'error'        => 'El árbol se encuentra en período de enfriamiento.',
                    'next_care_at' => $tree->next_care_at->toIso8601ZuluString(),
                ], 409);
            }

            //Aplicar el cuidado, sumando 1 cada cuidado y recupera 20 de salud, con un máximo de 100.
            $tree->progress += 1;
            $tree->health = min(100, $tree->health + 20);

            //Llega a 5 cuidados, sube de nivel, y se reinicia el proceso
            if ($tree->progress >= 5) {
                $tree->level += 1;
                $tree->progress = 0;
            }

            //El árbol llega a nivel 10, deja de crecer y pasa a estado MATURE
            if ($tree->level >= 10) {
                $tree->status = 'MATURE';
            }

            //Se registra el ultimo cuidado y se bloquea la opcion de cuidar hasta que pasen 60 minutos
            $tree->last_cared_at = now();
            $tree->next_care_at  = now()->addMinutes(60);
            $tree->save();

            return response()->json([
                'message' => 'Cuidado aplicado con éxito',
                'tree'    => new TreeResource($tree),
            ], 200);
        });
    }



}
