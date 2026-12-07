<?php

namespace App\Http\Controllers;

use App\Support\Cron\CronRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endereço chamado pelo cron da hospedagem (CronJob da KingHost ou serviço externo).
 * Protegido pelo cabeçalho X-Cron-Auth, que precisa ser igual a CRON_TOKEN no .env.
 */
class CronController extends Controller
{
    public function __invoke(Request $request, CronRunner $runner): JsonResponse
    {
        $expected = (string) config('app.cron_token');
        $given = (string) $request->header('X-Cron-Auth', '');

        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(404);
        }

        @set_time_limit(300);
        ignore_user_abort(true);

        return response()->json($runner->runDue());
    }
}
