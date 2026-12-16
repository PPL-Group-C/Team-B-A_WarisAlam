<?php

namespace App\Http\Controllers;

use App\Models\ReputationEvent;
use Illuminate\Http\Request;

class ReputationController extends Controller
{
    /** The logged-in citizen's own points and the history behind them. */
    public function index(Request $request)
    {
        $user = $request->user();

        return view('reputation.index', [
            'points' => (int) $user->reputation_points,
            'events' => ReputationEvent::with('report.site')
                ->where('user_id', $user->id)
                ->latest('updated_at')
                ->paginate(15),
        ]);
    }
}
