<?php

namespace App\Modules\Insights\Console;

use App\Modules\Accounts\Models\InstagramAccount;
use Illuminate\Support\Collection;

class InstagramAccountsQuery
{
    /** @return Collection<int, InstagramAccount> */
    public function resolve(?string $filter): Collection
    {
        $query = InstagramAccount::active();

        if ($filter) {
            $query->where(fn ($q) => $q->where('id', ctype_digit($filter) ? (int) $filter : 0)
                ->orWhere('username', ltrim($filter, '@')));
        }

        return $query->get();
    }
}
