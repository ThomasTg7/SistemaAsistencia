<?php

namespace App\Http\Controllers\Accesos;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class CuentaController extends Controller
{
    public function index(): View
    {
        return view('cuenta');
    }
}
