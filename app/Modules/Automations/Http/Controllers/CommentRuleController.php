<?php

namespace App\Modules\Automations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Automations\Models\CommentRule;
use App\Modules\Automations\Services\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CommentRuleController extends Controller
{
    public function create(): View
    {
        return view('automations::rule-form', ['rule' => new CommentRule(['active' => true, 'position' => CommentRule::max('position') + 1])]);
    }

    public function store(Request $request): RedirectResponse
    {
        CommentRule::create($this->data($request));

        return redirect()->route('automations.index')->with('status', 'Regra criada.');
    }

    public function edit(CommentRule $rule): View
    {
        return view('automations::rule-form', ['rule' => $rule]);
    }

    public function update(Request $request, CommentRule $rule): RedirectResponse
    {
        $rule->update($this->data($request));

        return redirect()->route('automations.index')->with('status', 'Regra atualizada.');
    }

    public function toggle(CommentRule $rule): RedirectResponse
    {
        $rule->update(['active' => ! $rule->active]);

        return back()->with('status', $rule->active ? 'Regra ativada.' : 'Regra pausada.');
    }

    public function destroy(CommentRule $rule): RedirectResponse
    {
        $rule->delete();

        return redirect()->route('automations.index')->with('status', 'Regra apagada.');
    }

    private function data(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'replies' => ['nullable', 'string', 'max:5000'],
            'private_reply' => ['nullable', 'string', 'max:1000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['name' => 'nome', 'replies' => 'respostas', 'private_reply' => 'mensagem no Direct']);

        $replies = Text::lines($request->input('replies'));
        $errors = [];
        foreach ($replies as $reply) {
            if (mb_strlen($reply) > 300) {
                $errors['replies'] = 'Cada resposta pode ter até 300 caracteres. Respostas curtas parecem mais naturais.';
            }
        }
        if (! $replies && ! $request->filled('private_reply') && ! $request->boolean('hide')) {
            $errors['replies'] = 'Escreva ao menos uma resposta, uma mensagem no Direct ou marque para ocultar o comentário.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $request->input('name'),
            'keywords' => Text::keywords($request->input('keywords')) ?: null,
            'replies' => $replies ?: null,
            'private_reply' => trim((string) $request->input('private_reply')) ?: null,
            'hide' => $request->boolean('hide'),
            'active' => $request->boolean('active'),
            'position' => (int) $request->input('position', 0),
        ];
    }
}
