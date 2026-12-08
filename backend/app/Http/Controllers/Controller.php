<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/** Chaque contrôleur appelle authorize() avant tout accès aux données (CDC §6.2). */
abstract class Controller
{
    use AuthorizesRequests;
}
