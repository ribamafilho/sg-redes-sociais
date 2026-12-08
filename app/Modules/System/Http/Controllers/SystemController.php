<?php

namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\System\Console\BackupCommand;
use App\Modules\System\Models\ActivityLog;
use App\Modules\System\Models\SystemAlert;
use App\Support\Cron\CronRunner;
use App\Support\Meta\MetaUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemController extends Controller
{
    public function index(Request $request, CronRunner $cron): View
    {
        $module = $request->query('modulo');
        $backups = collect(glob(BackupCommand::dir().'/backup-*.json.gz') ?: [])
            ->sortDesc()->values()
            ->map(fn ($f) => ['name' => basename($f), 'size' => BackupCommand::size(filesize($f)), 'at' => \Illuminate\Support\Carbon::createFromTimestamp(filemtime($f), config('app.timezone'))]);

        return view('system::index', [
            'alerts' => SystemAlert::open()->orderByRaw("level = 'critical' desc")->latest('last_seen_at')->get(),
            'resolved' => SystemAlert::whereNotNull('resolved_at')->latest('resolved_at')->limit(5)->get(),
            'activity' => ActivityLog::when($module, fn ($q) => $q->where('module', $module))->latest('id')->paginate(30)->withQueryString(),
            'modules' => ActivityLog::distinct()->orderBy('module')->pluck('module'),
            'module' => $module,
            'tasks' => collect($cron->tasks())->map(fn ($t) => ['task' => $t, 'last' => $cron->lastRun($t)]),
            'heartbeat' => $cron->heartbeat(),
            'usage' => MetaUsage::current(),
            'accounts' => InstagramAccount::all(),
            'backups' => $backups,
            'alertEmail' => config('system.alert_email'),
            'mailReady' => config('mail.default') !== 'log',
        ]);
    }

    public function resolveAlert(SystemAlert $alert): RedirectResponse
    {
        $alert->update(['resolved_at' => now()]);

        return back()->with('status', 'Alerta marcado como resolvido.');
    }

    public function backupNow(): RedirectResponse
    {
        $code = Artisan::call('app:backup');

        return back()->with($code === 0 ? 'status' : 'error', $code === 0 ? 'Backup feito.' : 'O backup falhou. Veja os alertas.');
    }

    public function download(string $file): BinaryFileResponse
    {
        $path = BackupCommand::dir().'/'.basename($file);
        abort_unless(preg_match('/^backup-[\d-]+\.json\.gz$/', basename($file)) && is_file($path), 404);

        return response()->download($path);
    }

    /** Endereço público e simples para monitoramento externo: 200 se o cron está vivo, 503 se não. */
    public function health(CronRunner $cron): JsonResponse
    {
        $beat = $cron->heartbeat();
        $ok = $beat && $beat->gt(now()->subMinutes(20));

        return response()->json(['cron' => $ok ? 'ok' : 'parado'], $ok ? 200 : 503);
    }
}
