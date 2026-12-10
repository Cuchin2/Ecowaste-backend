<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
public function update(Request $request)
{
    $user = Auth::user();

    // 1. Validar los datos
    $request->validate([
        'first_name' => 'required|string|max:255',
        'paternal_lastname' => 'required|string|max:255',
        'maternal_lastname' => 'required|string|max:255',
        'document_type' => ['required', Rule::in(['DNI', 'CE', 'PAS'])],
        'document_number' => [
            'required',
            'string',
            'max:20',
            Rule::unique('profiles', 'document_number')->ignore($user->profile?->id),
        ],
        'phone' => 'nullable|string|max:20',
    ]);

    // 2. Actualizar el nombre del usuario (se guarda en la tabla users)
    $user->name = $request->first_name;
    $user->save();

    // 3. Preparar los datos exclusivos del perfil (excluimos first_name)
    $profileData = $request->only([
        'paternal_lastname', 
        'maternal_lastname', 
        'document_type', 
        'document_number', 
        'phone'
    ]);

    // 4. Actualizar o crear el perfil (por si el usuario no tiene uno aún)
    if ($user->profile) {
        $user->profile->update($profileData);
    } else {
        $user->profile()->create($profileData);
    }

    // 5. Recargar la relación para devolver los datos frescos al frontend
    $user->load('profile');

    return response()->json([
        'message' => 'Datos actualizados correctamente',
        'user' => $user,
        'profile' => $user->profile,
    ]);
}

    public function show(Request $request)
    {
        $user = $request->user();
        $profile = $user->profile; // relación hasOne
        return response()->json([
            'profile' => $profile,
            'user' => $user,       // ← para que el frontend tenga el nombre
        ]);
    }
}
