<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Perfil;
use App\Models\PermisoPerfil;
use App\Models\Modulo;
use App\Http\Response\ApiResponse;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class PerfilController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {        
        $perfil = Perfil::select(
            'perfil.*', 
            DB::raw("IF(perfil.flag_activo = 1, 'Activo', 'Inactivo') AS estado")
        )->get();
            
        return ApiResponse::success('ok', Response::HTTP_OK, $perfil);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|string|max:20',
        ], getMessageApi());

        if($validator->fails()) {
            return ApiResponse::error('Error de validación', Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors());
        }

        DB::beginTransaction();
            $perfil = Perfil::create($request->all());
             
            if (isset($request->permiso) && count($request->permiso) > 0) {
                $dataPermiso = [];
                
                foreach ($request->permiso as $key => $value) {
                    $dataPermiso[] = [
                        'id_perfil' => $perfil->id_perfil,
                        'id_menu' => $value,
                        'created_at' => now(),
                        'updated_at'=> now()
                    ];
                }

                PermisoPerfil::insert($dataPermiso);
            }
        DB::commit();
        
        return ApiResponse::success('Se registró exitosamente', Response::HTTP_CREATED, $perfil);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $perfil = Perfil::findOrFail($id);
        return ApiResponse::success('ok', Response::HTTP_OK, $perfil);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $perfil = Perfil::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'descripcion' => 'required|string|max:20',
        ], getMessageApi());

        if($validator->fails()){
            return ApiResponse::error('Error de validación', Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors());
        }

        DB::beginTransaction();
            $id_perfil = $perfil->id_perfil;
            $perfil->update($request->all());
             
            if (isset($request->permiso) && count($request->permiso) > 0) {
                PermisoPerfil::where('id_perfil', $id_perfil)->delete();
                
                $dataPermiso = [];
                foreach ($request->permiso as $key => $value) {
                    $dataPermiso[] = [
                        'id_perfil' => $id_perfil,
                        'id_menu' => $value,
                        'created_at' => now(),
                        'updated_at'=> now()
                    ];
                }

                PermisoPerfil::insert($dataPermiso);
            }
        DB::commit();
        
        return ApiResponse::success('Se actualizó exitosamente', Response::HTTP_OK, $perfil);
    }

    /**
     * Remove the specified resource from storage.
    */
    public function destroy($id)
    {
        $perfil = Perfil::findOrFail($id);
        
        DB::beginTransaction();
            PermisoPerfil::where('id_perfil', $id)->delete();
            $perfil->delete();
        DB::commit();

        return ApiResponse::success('Se eliminó exitosamente', Response::HTTP_OK);
    }

    /**
     * disable the specified resource from storage.
    */
    public function toggleActive($id)
    {
        $perfil = Perfil::findOrFail($id);
        $perfil->flag_activo = !$perfil->flag_activo;
        $perfil->save();

        return ApiResponse::success('Se '. ($perfil->flag_activo ? 'activo' : 'desactivo') .' exitosamente', Response::HTTP_OK);
    }
    
    /**
     * Display a listing of the resource.
     */
    public function listPermisos(Request $request, $id_perfil)
    {
        $modulo = Modulo::whereHas('menu', function ($query) use ($id_perfil) {
            
            $query->join('permiso_perfil', 'permiso_perfil.id_menu', '=', 'menu.id_menu')
            ->where('permiso_perfil.id_perfil', '=', $id_perfil);

        })->with(['menu' => function ($query) use ($id_perfil) {
            
            $query->join('permiso_perfil', 'permiso_perfil.id_menu', '=', 'menu.id_menu')
            ->where('permiso_perfil.id_perfil', '=', $id_perfil)->orderBy('menu.nro_orden', 'asc');

        }])->orderBy('modulo.nro_orden', 'asc')->get();

        return ApiResponse::success('ok', Response::HTTP_OK, $modulo);
    }
}