<?php

namespace Modules\Menu\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Menu\Support\MenuExport;
use Modules\Menu\Support\MenuImporter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MenuImportController extends Controller
{
    public function show(): View
    {
        return view('menu::import.show', ['columns' => MenuImporter::COLUMNS]);
    }

    /** Upload → parse → dry run. The plan is kept on disk until confirmed. */
    public function preview(Request $request, MenuImporter $importer): View|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240']]);

        $file = $request->file('file');
        $parsed = $importer->parse($file->getRealPath(), $file->getClientOriginalExtension());

        if ($parsed['missing']) {
            return back()->with('error', 'Could not find these columns: '.collect($parsed['missing'])
                ->map(fn ($c) => MenuImporter::COLUMNS[$c])->join(', ').'. Check the first row has column names, or start from the template.');
        }

        $plan = $importer->plan($parsed);
        $token = (string) Str::ulid();
        Storage::put($this->path($request, $token), json_encode($plan));

        return view('menu::import.preview', [
            'plan' => $plan,
            'token' => $token,
            'unmapped' => $parsed['unmapped'],
            'fileName' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    public function commit(Request $request, MenuImporter $importer): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'ulid']])['token'];
        $path = $this->path($request, $token);

        if (! Storage::exists($path)) {
            return redirect()->route('menu.import.show')->with('error', 'This preview has expired. Upload the file again.');
        }

        [$created, $updated] = $importer->commit(json_decode(Storage::get($path), true));
        Storage::delete($path);

        return redirect()->route('menu.items.index')->with('success', "Menu imported: {$created} items added, {$updated} updated.");
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new MenuExport(collect([
            ['Starters', null, 'Paneer Tikka', 'PT', 'Half', 180, 'Veg', 'GST 5%', 'Kitchen', 'Cottage cheese grilled in tandoor', '996331', null, 'Yes'],
            ['Starters', null, 'Paneer Tikka', 'PT', 'Full', 320, 'Veg', 'GST 5%', 'Kitchen', 'Cottage cheese grilled in tandoor', '996331', null, 'Yes'],
            ['Main Course', null, 'Butter Chicken', 'BC', null, 380, 'Non Veg', 'GST 5%', 'Kitchen', null, '996331', null, 'Yes'],
            ['Mocktails', 'Beverages', 'Virgin Mojito', 'VM', null, 160, 'Veg', 'GST 5%', 'Bar', null, null, null, 'Yes'],
        ])), 'menu-import-template.xlsx');
    }

    public function export(MenuImporter $importer): BinaryFileResponse
    {
        return Excel::download(new MenuExport($importer->exportRows()), 'menu-'.now()->format('Y-m-d').'.xlsx');
    }

    protected function path(Request $request, string $token): string
    {
        return "imports/{$request->user()->tenant_id}/{$token}.json";
    }
}
