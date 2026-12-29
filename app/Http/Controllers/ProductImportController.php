<?php

namespace App\Http\Controllers;

use App\Exports\ProductsTemplateExport;
use App\Services\ProductImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImportController extends Controller
{
    public function index(): View
    {
        return view('products.import');
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new ProductsTemplateExport, 'urun-sablonu.xlsx');
    }

    public function preview(Request $request, ProductImportService $importService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        try {
            $preview = $importService->parse($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $token = (string) Str::uuid();

        $request->session()->put('product_import_preview_'.$token, $preview);

        return redirect()->route('products.import.preview.show', $token);
    }

    public function showPreview(string $token, Request $request): View|RedirectResponse
    {
        $preview = $request->session()->get('product_import_preview_'.$token);

        if (! is_array($preview)) {
            return redirect()->route('products.import.index')
                ->with('error', 'Önizleme bulunamadı. Dosyayı yeniden yükleyin.');
        }

        return view('products.import-preview', [
            'token' => $token,
            'preview' => $preview,
        ]);
    }

    public function confirm(string $token, Request $request, ProductImportService $importService): RedirectResponse
    {
        $preview = $request->session()->pull('product_import_preview_'.$token);

        if (! is_array($preview)) {
            return redirect()->route('products.import.index')
                ->with('error', 'Önizleme bulunamadı. Dosyayı yeniden yükleyin.');
        }

        $result = $importService->confirm($preview);

        if ($result['imported'] > 0) {
            return redirect()->route('products.index')
                ->with('success', $result['imported'].' ürün aktarıldı, '.$result['skipped'].' satır atlandı, '
                    .$result['movements'].' açılış stoğu hareketi kaydedildi.');
        }

        return redirect()->route('products.index')
            ->with('error', 'Aktarılacak geçerli satır yok. '.$result['skipped'].' satır atlandı.');
    }
}
