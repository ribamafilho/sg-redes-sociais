<?php

namespace App\Modules\Automations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Automations\Models\DmFlow;
use App\Modules\Automations\Services\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DmFlowController extends Controller
{
    public function create(): View
    {
        return view('automations::flow-form', ['flow' => new DmFlow(['active' => true, 'steps' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        DmFlow::create($this->data($request));

        return redirect()->route('automations.index', ['aba' => 'direct'])->with('status', 'Fluxo criado.');
    }

    public function edit(DmFlow $flow): View
    {
        return view('automations::flow-form', ['flow' => $flow]);
    }

    public function update(Request $request, DmFlow $flow): RedirectResponse
    {
        $flow->update($this->data($request));

        return redirect()->route('automations.index', ['aba' => 'direct'])->with('status', 'Fluxo atualizado.');
    }

    public function toggle(DmFlow $flow): RedirectResponse
    {
        $flow->update(['active' => ! $flow->active]);

        return back()->with('status', $flow->active ? 'Fluxo ativado.' : 'Fluxo pausado.');
    }

    public function destroy(DmFlow $flow): RedirectResponse
    {
        $flow->delete();

        return redirect()->route('automations.index', ['aba' => 'direct'])->with('status', 'Fluxo apagado.');
    }

    private function data(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'keywords' => ['required', 'string', 'max:1000'],
            'steps' => ['array', 'max:'.DmFlow::MAX_STEPS],
            'steps.*.text' => ['nullable', 'string', 'max:1000'],
            'steps.*.options' => ['array', 'max:'.DmFlow::MAX_OPTIONS],
            'steps.*.options.*.label' => ['nullable', 'string', 'max:'.DmFlow::LABEL_MAX],
            'steps.*.options.*.next' => ['nullable', 'integer', 'min:0', 'max:'.DmFlow::MAX_STEPS],
        ], [
            'steps.*.options.*.label.max' => 'Cada botão pode ter até '.DmFlow::LABEL_MAX.' caracteres (limite do Instagram).',
        ], ['name' => 'nome', 'keywords' => 'palavras que iniciam o fluxo']);

        $steps = [];
        foreach (array_values($request->input('steps', [])) as $raw) {
            $options = [];
            foreach ($raw['options'] ?? [] as $option) {
                $label = trim((string) ($option['label'] ?? ''));
                if ($label !== '') {
                    $options[] = ['label' => $label, 'next' => (int) ($option['next'] ?? 0)];
                }
            }
            $steps[] = ['text' => trim((string) ($raw['text'] ?? '')), 'options' => $options];
        }
        while ($steps && end($steps)['text'] === '' && ! end($steps)['options']) {
            array_pop($steps);
        }

        $errors = [];
        if (! $steps) {
            $errors['steps'] = 'Escreva ao menos a primeira mensagem do fluxo.';
        }
        foreach ($steps as $i => $step) {
            $n = $i + 1;
            if ($step['text'] === '') {
                $errors["steps.{$i}.text"] = "A etapa {$n} está sem mensagem.";
            }
            foreach ($step['options'] as $option) {
                if ($option['next'] > count($steps)) {
                    $errors["steps.{$i}.options"] = "Na etapa {$n}, o botão \"{$option['label']}\" leva para uma etapa que não existe.";
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $request->input('name'),
            'keywords' => Text::keywords($request->input('keywords')),
            'steps' => $steps,
            'active' => $request->boolean('active'),
        ];
    }
}
