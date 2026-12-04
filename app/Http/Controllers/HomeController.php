<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'rooms' => Room::where('status', Room::STATUS_AVAILABLE)
                ->with(['property', 'photos'])
                ->orderBy('room_number')
                ->get(),
        ]);
    }
}
