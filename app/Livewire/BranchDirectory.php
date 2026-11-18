<?php

namespace App\Livewire;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class BranchDirectory extends Component
{
    public string $search = '';

    /** @return Builder<Branch> */
    protected function branches(): Builder
    {
        Gate::authorize('viewAny', Branch::class);

        $query = Branch::query()->orderBy('code');
        if (! auth()->user()->hasPermission('sucursales.ver_todas')) {
            $query->whereIn('id', auth()->user()->assignedBranches()->select('branches.id'));
            $query->withCount(['cashDrawers' => fn ($drawers) => $drawers->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'))]);
        } else {
            $query->withCount('cashDrawers');
        }

        $search = trim($this->search);
        if ($search !== '') {
            $query->where(fn (Builder $builder) => $builder->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'));
        }

        return $query;
    }

    public function render()
    {
        return view('livewire.branch-directory', ['branches' => $this->branches()->get()]);
    }
}
