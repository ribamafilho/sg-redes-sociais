<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Publishing\Models\MentionList;
use App\Modules\Publishing\Models\Publication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MentionListController extends Controller
{
    public function index(): View
    {
        return view('publishing::lists.index', ['lists' => MentionList::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        MentionList::create($this->validated($request));

        return redirect()->route('publications.lists.index')->with('status', 'Lista criada.');
    }

    public function edit(MentionList $list): View
    {
        return view('publishing::lists.edit', compact('list'));
    }

    public function update(Request $request, MentionList $list): RedirectResponse
    {
        $list->update($this->validated($request));

        return redirect()->route('publications.lists.index')->with('status', 'Lista atualizada.');
    }

    public function destroy(MentionList $list): RedirectResponse
    {
        $list->delete();

        return redirect()->route('publications.lists.index')->with('status', 'Lista apagada.');
    }

    /** @return array{name: string, usernames: list<string>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'usernames' => ['required', 'string', 'max:2000'],
        ], [], ['name' => 'nome', 'usernames' => 'perfis']);

        $usernames = MentionList::parseUsernames($data['usernames']);
        $invalid = array_filter($usernames, fn ($u) => ! MentionList::isValidUsername($u));
        if ($invalid) {
            throw ValidationException::withMessages(['usernames' => 'Perfis inválidos: @'.implode(', @', $invalid)]);
        }
        if (count($usernames) > Publication::MAX_MENTIONS) {
            throw ValidationException::withMessages(['usernames' => 'O Instagram aceita no máximo '.Publication::MAX_MENTIONS.' marcações por publicação.']);
        }

        return ['name' => $data['name'], 'usernames' => $usernames];
    }
}
