<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\RqcInspection;
use App\Models\TqcInspection;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'summary' => [
                'models_active' => ProductionModel::query()->where('is_active', true)->count(),
                'cells_total' => Cell::query()->count(),
                'rqc_sessions' => RqcInspection::query()->count(),
                'tqc_inspections' => TqcInspection::query()->count(),
                'users_active' => User::query()->where('is_active', true)->count(),
            ],
        ]);
    }
}
