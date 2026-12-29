<?php

namespace App\Livewire\Products;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'search')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $search = trim($this->search);

        $products = Product::query()
            ->when($search !== '', function ($query) use ($search): void {
                $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $term = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function ($q) use ($operator, $term): void {
                    $q->where('name', $operator, $term)
                        ->orWhere('sku', $operator, $term)
                        ->orWhere('barcode', $operator, $term);
                });
            })
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.products.index', [
            'products' => $products,
            'search' => $search,
        ]);
    }
}
