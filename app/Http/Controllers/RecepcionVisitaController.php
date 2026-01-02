<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Visita;
use App\Models\TrackingVisita;
use App\Http\Response\ApiResponse;
use App\Models\Usuario;
use App\Models\Visitante;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class RecepcionVisitaController extends Controller
{
    /**
        * Display a listing of the resource.
    */
  public function index(Request $request)
{
    $id_usuario = getValueToken($request, 'sub');

    // Obtener el usuario autenticado
    $usuario = Usuario::find($id_usuario);

    // Base del query
    $query = Visita::select(
        'visita.*',
        'visitante.*',
        'visita.id_visita',
        'visita.fecha_hora_visita',
        DB::raw("DATE_FORMAT(visita.fecha_hora_visita, '%d/%m/%Y %H:%i:%s') AS fecha_hora_visita"),
        DB::raw("CONCAT(visitante.nombres, ', ', visitante.apellidos) AS nombre_completo_visitante"),
        'visitante.nro_documento AS nro_documento_visitante',
        'propiedad.nro_interior AS propiedad',
        'edificacion.descripcion AS edificacion',
        'motivo.descripcion AS motivo',
        'visita.placa_vehiculo',
        'propiedad.id_edificacion',
        DB::raw("IF(visita.flag_movilidad = 1, 'SI', 'NO') AS movilidad"),
        DB::raw("MAX(tracking_visita.estado) AS estado")
    )
        ->join('usuario as usuario_visita', 'usuario_visita.id_usuario', '=', 'visita.id_usuario_visita')
        ->leftJoin('usuario as usuario_seguridad', 'usuario_seguridad.id_usuario', '=', 'visita.id_usuario_seguridad')
        ->join('propiedad', 'propiedad.id_propiedad', '=', 'visita.id_propiedad')
        ->join('edificacion', 'edificacion.id_edificacion', '=', 'propiedad.id_edificacion')
        ->join('visitante', 'visitante.id_visitante', '=', 'visita.id_visitante')
        ->join('motivo', 'motivo.id_motivo', '=', 'visita.id_motivo')
        ->leftJoin('tracking_visita', 'tracking_visita.id_visita', '=', 'visita.id_visita')
        ->groupBy('visita.id_visita');

    // Si NO es administrador (id_perfil != 1), filtra solo sus visitas
    if ($usuario->id_perfil != 1) {
        $query->where('visita.id_usuario_visita', $id_usuario);
    }

    $visitas = $query->get();

    return ApiResponse::success('OK', Response::HTTP_OK, $visitas);
}


    
    /**
        * Store a newly created resource in storage.
    */
    public function store(Request $request)
{
    $validator = Validator::make($request->all(), [
        'id_usuario_visita' => 'required|numeric|exists:usuario,id_usuario',
        'id_usuario_seguridad' => 'required|numeric|exists:usuario,id_usuario',
        'id_edificacion' => 'required|numeric|exists:edificacion,id_edificacion',
        'id_propiedad' => 'required|numeric|exists:propiedad,id_propiedad',
        'id_visitante' => 'required|numeric|exists:visitante,id_visitante',
        'id_motivo' => 'required|numeric|exists:motivo,id_motivo',
        'fecha_hora_visita' => 'required|date_format:Y-m-d H:i:s',
        'flag_movilidad' => 'required|boolean',
        'placa_vehiculo' => 'string|max:10|nullable',
        'observacion' => 'string|max:255',
    ], getMessageApi());

    $validator->setAttributeNames([
        'id_edificacion' => 'edificacion',
        'id_propiedad' => 'propiedad'
    ]);

    if ($validator->fails()) {
        return ApiResponse::error('Error de validación', Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors());
    }

    DB::beginTransaction();
    try {
        $paramet['id_usuario_registro'] = getValueToken($request, 'sub');
        $request->merge($paramet);

        // Crear la visita usando Eloquent
        $visita = Visita::create($request->all());

        // Crear el registro de tracking usando Eloquent
        $trackingVisita = new TrackingVisita();
        $trackingVisita->id_visita = $visita->id_visita;
        $trackingVisita->estado = 'pendiente';
        $trackingVisita->id_usuario_registro = $paramet['id_usuario_registro'];
        $trackingVisita->save();

        DB::commit();
        return ApiResponse::success('Se registró exitosamente', Response::HTTP_CREATED, $visita);
    } catch (\Exception $e) {
        DB::rollBack();
        return ApiResponse::error('Error en el registro', Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage());
    }
}


    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $visita = Visita::with('usuario_solicitante', 'usuario_seguridad', 'propiedad', 'visitante', 'motivo')->findOrFail($id);
        return ApiResponse::success('ok', Response::HTTP_OK, $visita);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $visita = Visita::findOrFail($id);
    
        $validator = Validator::make($request->all(), [
            'id_usuario_visita' => 'required|numeric|exists:usuario,id_usuario',
            'id_edificacion' => 'required|numeric|exists:edificacion,id_edificacion',
            'id_propiedad' => 'required|numeric|exists:propiedad,id_propiedad',
            'id_visitante' => 'required|numeric|exists:visitante,id_visitante',
            'id_motivo' => 'required|numeric|exists:motivo,id_motivo',
            'fecha_hora_visita' => 'required|date_format:Y-m-d H:i:s',
            'placa_vehiculo' => 'string|max:10|nullable',
            'flag_movilidad' => 'required|boolean',
            'observacion' => 'string|max:255',
        ], getMessageApi());
                
        $validator->setAttributeNames([            
            'id_edificacion' => 'edificacion',
            'id_propiedad' => 'propiedad'
        ]);
        
        if ($validator->fails()) {
            return ApiResponse::error('Error de validación', Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors());
        }

        $paramet['fecha_visita'] = date('Y-m-d', strtotime($request->fecha_visita));
        $request->merge($paramet);
            
        $visita->update($request->all());
        return ApiResponse::success('Se actualizó exitosamente', Response::HTTP_OK, $visita);
    }
    

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
{
    DB::beginTransaction();

    try {
        // Buscar la visita por su ID
        $visita = Visita::findOrFail($id);

        // Eliminar todos los registros de tracking_visita asociados a esta visita
        TrackingVisita::where('id_visita', $visita->id_visita)->delete();

        // Eliminar la visita principal
        $visita->delete();

        DB::commit();

        return ApiResponse::success('Se eliminó exitosamente', Response::HTTP_OK);
    } catch (\Exception $e) {
        DB::rollBack();
        return ApiResponse::error('Error al eliminar la visita', Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage());
    }
}

    public function changeState(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'estado' => 'required|in:pendiente,progreso,finalizado'
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Error de validación', Response::HTTP_UNPROCESSABLE_ENTITY, $validator->errors());
        }

        try {
            $visita = Visita::findOrFail($id);
            
            // Verificar si ya existe un registro en tracking_visita para esta visita
            $trackingVisita = DB::table('tracking_visita')
                ->where('id_visita', $visita->id_visita)
                ->first();

            if ($trackingVisita) {
                // Si ya existe, actualizar el estado
                DB::table('tracking_visita')
                    ->where('id_visita', $visita->id_visita)
                    ->update(['estado' => $request->estado]);
            } else {
                // Si no existe, insertar un nuevo registro
                DB::table('tracking_visita')->insert([
                    'id_visita' => $visita->id_visita,
                    'estado' => $request->estado,
                    'id_usuario_registro' => getValueToken($request, 'sub')
                ]);
            }

            // Actualizar el estado en la visita principal
            $visita->update(['estado' => $request->estado]);

            return ApiResponse::success('Estado actualizado exitosamente', Response::HTTP_OK, $visita);
        } catch (\Exception $e) {
            return ApiResponse::error('Error en la actualización', Response::HTTP_INTERNAL_SERVER_ERROR, $e->getMessage());
        }
    }
    public function obtenerRostros(Request $request)
{
    $id_usuario = getValueToken($request, 'sub');

    // Obtener solo los visitantes que tienen visitas registradas por el usuario
    $visitantes = Visitante::whereHas('visitas', function ($q) use ($id_usuario) {
        $q->where('id_usuario_visita', $id_usuario);
    })->get();

    $rostros = $visitantes->map(function ($v) {
        return [
            'id' => $v->id_visitante,
            'nombre' => "{$v->nombres} {$v->apellidos}",
            'foto' => asset('storage/fotos/' . $v->foto),
        ];
    });

    return response()->json($rostros);
}
public function obtenerFotoVisitante($id)
{
    $visitante = Visitante::findOrFail($id);

    if (!$visitante->foto || !file_exists(storage_path('app/public/fotos/' . $visitante->foto))) {
        return response()->json(['error' => 'Foto no encontrada'], 404);
    }

    $path = storage_path('app/public/fotos/' . $visitante->foto);
    return response()->file($path);
}




}

