<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSchedule;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Monitoring Live.
 * - index: Pusat Pantau — semua peserta dari semua sesi (data dari polling /api/monitor/semua).
 * - show : detail satu sesi/kelas (data dari polling /api/monitor/{schedule}).
 */
class MonitoringController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.monitoring-center');
    }

    public function show(Request $request, ExamSchedule $schedule): View
    {
        abort_unless(ExamSchedule::query()->visibleTo($request->user())->whereKey($schedule->id)->exists(), 403);
        $schedule->load('exam.subject', 'classroom', 'supervisors');

        return view('admin.monitoring', ['schedule' => $schedule]);
    }
}
