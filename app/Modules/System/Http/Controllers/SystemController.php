<?php

namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\System\Console\BackupCommand;
use App\Modules\System\Models\ActivityLog;
use App\Modules\System\Models\SystemAlert;
use App\Modules\System\Services\BackupRestorer;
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
            'accounts' => InstagramAccount::where('status', '!=', InstagramAccount::STATUS_DISCONNECTED)->get(),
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
        abort_unless(preg_match('/^backup-[\w-]+\.json\.gz$/', basename($file)) && is_file($path), 404);

        return response()->download($path);
    }

    public function restore(Request $request, string $file, BackupRestorer $restorer): RedirectResponse
    {
        $request->validate(['confirmacao' => ['required', 'in:RESTAURAR']], ['confirmacao.*' => 'Digite RESTAURAR para confirmar.']);
        try {
            BackupRestorer::path($file);
            if (Artisan::call('app:backup', ['--suffix' => '-antes-de-restaurar']) !== 0) {
                return back()->with('error', 'Não consegui salvar uma cópia do estado atual, então não restaurei nada.');
            }
            $restorer->restoreAll($file);
        } catch (\Throwable $e) {
            return back()->with('error', 'A restauração falhou e nada foi alterado: '.$e->getMessage());
        }

        return redirect()->route('system.index')->with('status', 'Banco restaurado. O estado de antes foi guardado como um backup novo, caso queira voltar.');
    }

    public function recover(string $file, BackupRestorer $restorer): RedirectResponse
    {
        try {
            $count = $restorer->recoverAccountData($file);
        } catch (\Throwable $e) {
            return back()->with('error', 'Não foi possível recuperar: '.$e->getMessage());
        }
        if (array_sum($count) === 0) {
            return back()->with('status', 'Esse backup não tem nada que esteja faltando hoje.');
        }

        return back()->with('status', 'Recuperado: '.collect($count)->filter()->map(fn ($n, $k) => "{$n} {$k}")->join(', ').'.');
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['arquivo' => ['required', 'file', 'max:204800']], [], ['arquivo' => 'arquivo de backup']);
        $original = $request->file('arquivo')->getClientOriginalName();
        $name = preg_match('/^backup-[\w-]+\.json\.gz$/', $original) ? $original : 'backup-enviado-'.now()->format('Y-m-d-His').'.json.gz';
        $head = @gzopen($request->file('arquivo')->getRealPath(), 'rb');
        $first = $head ? json_decode((string) gzgets($head), true) : null;
        $head && gzclose($head);
        if (! isset($first['table'])) {
            return back()->withErrors(['arquivo' => 'Esse arquivo não é um backup do sistema.']);
        }
        if (! is_dir(BackupCommand::dir())) {
            mkdir(BackupCommand::dir(), 0750, true);
        }
        $request->file('arquivo')->move(BackupCommand::dir(), $name);

        return back()->with('status', "Backup {$name} enviado. Agora é só escolher restaurar.");
    }

    /** Endereço público e simples para monitoramento externo: 200 se o cron está vivo, 503 se não. */
    public function health(CronRunner $cron): JsonResponse
    {
        $beat = $cron->heartbeat();
        $ok = $beat && $beat->gt(now()->subMinutes(20));

        return response()->json(['cron' => $ok ? 'ok' : 'parado'], $ok ? 200 : 503);
    }
}
