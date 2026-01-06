<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Usuario;

class InicioController extends Controller
{
    public function index()
    {
        // ✅ Obtener todos los usuarios para el selector (solo si es admin)
        $usuarios = auth()->user()->isAdmin() ? Usuario::all() : collect();
        
        return view('inicio', compact('usuarios'));
    }
}
