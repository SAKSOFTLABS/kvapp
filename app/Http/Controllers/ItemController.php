<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\MainStock;
use App\Models\StockTransaction;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Exception;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $query = Item::with('mainStock')
            ->withCount([
                'stockTransfers',
                'serviceItems',
                'stockTransactions as active_stock_transactions_count' => function ($q) {
                    $q->where('transaction_type', '!=', 'opening');
                },
                'staffStocks as active_staff_stocks_count' => function ($q) {
                    $q->where('quantity', '>', 0);
                },
            ]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('item_name', 'like', "%{$search}%")
                  ->orWhere('item_code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $items = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        return view('master.items.index', compact('items'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'item_name' => 'required|string|max:255',
            'item_code' => 'required|string|max:100|unique:items,item_code',
            'opening_stock' => 'required|numeric|min:0',
            'purchase_price' => 'required|numeric|min:0',
            'sales_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'status' => 'required|in:active,inactive',
        ]);

        DB::transaction(function () use ($validated) {
            $item = Item::create($validated);

            // Update main stock ledger
            MainStock::create([
                'item_id' => $item->id,
                'quantity' => $validated['opening_stock'],
            ]);

            if ($validated['opening_stock'] > 0) {
                StockTransaction::create([
                    'transaction_type' => 'opening',
                    'date' => now()->toDateString(),
                    'item_id' => $item->id,
                    'quantity' => $validated['opening_stock'],
                    'unit_price' => $validated['purchase_price'],
                    'supplier' => 'Opening Stock',
                    'remarks' => 'Item opening balance',
                    'created_by' => Auth::id(),
                ]);
            }

            ActivityLogService::log('CREATE_ITEM', "Created item {$item->item_name} ({$item->item_code}) with opening stock {$validated['opening_stock']}");
        });

        return redirect()->route('items.index')->with('success', 'Item created successfully.');
    }

    public function update(Request $request, $id)
    {
        $item = Item::findOrFail($id);

        $validated = $request->validate([
            'item_name' => 'required|string|max:255',
            'item_code' => 'required|string|max:100|unique:items,item_code,' . $id,
            'purchase_price' => 'required|numeric|min:0',
            'sales_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'status' => 'required|in:active,inactive',
        ]);

        $item->update($validated);

        ActivityLogService::log('UPDATE_ITEM', "Updated item {$item->item_name} ({$item->item_code})");

        return redirect()->route('items.index')->with('success', 'Item updated successfully.');
    }

    public function destroy($id)
    {
        $item = Item::findOrFail($id);

        if ($item->hasActiveTransactions()) {
            return back()->with('error', "Cannot delete item '{$item->item_name}' ({$item->item_code}) because it has active transaction records.");
        }

        DB::transaction(function () use ($item) {
            $item->stockTransactions()->delete();
            $item->staffStocks()->delete();
            $item->mainStock()->delete();
            $item->delete();
            ActivityLogService::log('DELETE_ITEM', "Deleted item {$item->item_name} ({$item->item_code})");
        });

        return redirect()->route('items.index')->with('success', 'Item deleted successfully.');
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'integer|exists:items,id',
        ], [
            'item_ids.required' => 'Please select at least one item to delete.',
            'item_ids.min' => 'Please select at least one item to delete.',
        ]);

        $items = Item::whereIn('id', $validated['item_ids'])->get();

        $deletedItems = [];
        $skippedItems = [];

        DB::transaction(function () use ($items, &$deletedItems, &$skippedItems) {
            foreach ($items as $item) {
                if ($item->hasActiveTransactions()) {
                    $skippedItems[] = "{$item->item_name} ({$item->item_code})";
                    continue;
                }

                $deletedItems[] = "{$item->item_name} ({$item->item_code})";
                $item->stockTransactions()->delete();
                $item->staffStocks()->delete();
                $item->mainStock()->delete();
                $item->delete();
            }

            if (count($deletedItems) > 0) {
                ActivityLogService::log(
                    'BULK_DELETE_ITEMS',
                    'Bulk deleted ' . count($deletedItems) . ' item(s): ' . implode(', ', array_slice($deletedItems, 0, 10)) . (count($deletedItems) > 10 ? ' ...' : '')
                );
            }
        });

        $deletedCount = count($deletedItems);
        $skippedCount = count($skippedItems);

        $formatSkipped = function (array $list, int $total): string {
            $preview = implode(', ', array_slice($list, 0, 5));
            if ($total > 5) {
                $preview .= ' and ' . ($total - 5) . ' more';
            }
            return $preview;
        };

        if ($deletedCount > 0 && $skippedCount > 0) {
            return redirect()->back()
                ->with('success', "Successfully deleted {$deletedCount} item(s).")
                ->with('warning', "Skipped {$skippedCount} item(s) with active transactions: " . $formatSkipped($skippedItems, $skippedCount) . '.');
        }

        if ($deletedCount > 0) {
            return redirect()->back()
                ->with('success', "Successfully deleted {$deletedCount} selected item(s).");
        }

        return redirect()->back()
            ->with('error', "No items were deleted. All {$skippedCount} selected item(s) have active transactions and were skipped: " . $formatSkipped($skippedItems, $skippedCount) . '.');
    }

    public function exportCsv()
    {
        $items = Item::with('mainStock')->get();
        $filename = "kerala_vision_items_" . date('Y-m-d') . ".csv";

        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($items) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID', 'Item Code', 'Item Name', 'Opening Stock', 'Current Main Stock', 'Purchase Price (₹)', 'Sales Price (₹)', 'Description', 'Status']);

            foreach ($items as $item) {
                fputcsv($file, [
                    $item->id,
                    $item->item_code,
                    $item->item_name,
                    $item->opening_stock,
                    $item->main_stock_qty,
                    $item->purchase_price,
                    $item->sales_price,
                    $item->description ?? '',
                    strtoupper($item->status),
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Map CSV header row column names (case-insensitive) to canonical field names.
     * Supports both Exported CSV format and Sample CSV format in any column order.
     */
    private function mapCsvHeaders(array $headerRow): array
    {
        $aliases = [
            'id' => ['id', 'item_id'],
            'item_code' => ['item_code', 'code', 'sku'],
            'item_name' => ['item_name', 'name', 'item'],
            'opening_stock' => ['opening_stock', 'opening_qty', 'opening_balance', 'opening'],
            'main_stock' => ['current_main_stock', 'main_stock', 'main_stock_qty', 'current_stock', 'stock_qty', 'stock'],
            'purchase_price' => ['purchase_price', 'cost_price', 'buy_price', 'purchase_rate'],
            'sales_price' => ['sales_price', 'sale_price', 'selling_price', 'sales_rate', 'selling_rate'],
            'description' => ['description', 'desc', 'remarks', 'notes'],
            'status' => ['status'],
        ];

        $map = [];
        foreach ($headerRow as $index => $rawHeader) {
            // Strip UTF-8 BOM if present
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeader);
            // Remove parenthetical units such as "(₹)", "(Rs)", "(INR)"
            $clean = preg_replace('/\([^)]*\)/u', '', $clean);
            // Keep only ASCII letters, digits, spaces, and underscores
            $clean = preg_replace('/[^a-zA-Z0-9\s_]/', '', $clean);
            $normalized = strtolower(trim(preg_replace('/[\s_]+/', '_', trim($clean)), '_'));

            foreach ($aliases as $field => $possibleNames) {
                if (in_array($normalized, $possibleNames, true) && !isset($map[$field])) {
                    $map[$field] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Parse numeric CSV values cleanly (strips currency symbols, commas, spaces).
     */
    private function parseCsvNumber($value): float
    {
        $cleaned = preg_replace('/[^0-9.\-]/', '', (string) $value);
        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }

    /**
     * Import items from CSV file (Super Admin Only)
     */
    public function importCsv(Request $request)
    {
        if (!Auth::user()->isAdmin()) {
            abort(403, 'Unauthorized access. Only Super Admin can import items.');
        }

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $file = $request->file('csv_file');
        $path = $file->getRealPath();

        $handle = fopen($path, 'r');
        if (!$handle) {
            return back()->with('error', 'Unable to read uploaded CSV file.');
        }

        $header = fgetcsv($handle, 0, ',');
        if (!$header || count($header) < 2) {
            fclose($handle);
            return back()->with('error', 'CSV file is empty or missing a valid header row.');
        }

        $colMap = $this->mapCsvHeaders($header);

        if (!isset($colMap['item_code']) || !isset($colMap['item_name'])) {
            fclose($handle);
            return back()->with(
                'error',
                "Invalid CSV header columns. Required columns 'Item Code' (item_code) and 'Item Name' (item_name) were not found. Please upload the exported CSV or download the Sample CSV template."
            );
        }

        $hasOpeningStockCol = isset($colMap['opening_stock']);
        $hasMainStockCol = isset($colMap['main_stock']);
        $hasPurchasePriceCol = isset($colMap['purchase_price']);
        $hasSalesPriceCol = isset($colMap['sales_price']);
        $hasDescriptionCol = isset($colMap['description']);
        $hasStatusCol = isset($colMap['status']);

        $createdCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                // Skip completely empty lines silently
                if (empty(array_filter($row, fn ($v) => trim((string) $v) !== ''))) {
                    continue;
                }

                $itemCode = trim((string) ($row[$colMap['item_code']] ?? ''));
                $itemName = trim((string) ($row[$colMap['item_name']] ?? ''));

                if ($itemName === '' || $itemCode === '') {
                    $skippedCount++;
                    continue;
                }

                $openingStock = $hasOpeningStockCol ? max(0.0, $this->parseCsvNumber($row[$colMap['opening_stock']] ?? 0)) : 0.0;
                $csvMainStock = $hasMainStockCol ? max(0.0, $this->parseCsvNumber($row[$colMap['main_stock']] ?? 0)) : 0.0;
                $purchasePrice = $hasPurchasePriceCol ? max(0.0, $this->parseCsvNumber($row[$colMap['purchase_price']] ?? 0)) : 0.0;
                $salesPrice = $hasSalesPriceCol ? max(0.0, $this->parseCsvNumber($row[$colMap['sales_price']] ?? 0)) : 0.0;
                $description = $hasDescriptionCol ? trim((string) ($row[$colMap['description']] ?? '')) : null;
                $status = $hasStatusCol ? strtolower(trim((string) ($row[$colMap['status']] ?? 'active'))) : 'active';
                if (!in_array($status, ['active', 'inactive'], true)) {
                    $status = 'active';
                }

                $existing = Item::where('item_code', $itemCode)->first();
                if ($existing) {
                    $updateData = [
                        'item_name' => $itemName,
                    ];
                    if ($hasPurchasePriceCol) {
                        $updateData['purchase_price'] = $purchasePrice;
                    }
                    if ($hasSalesPriceCol) {
                        $updateData['sales_price'] = $salesPrice;
                    }
                    if ($hasDescriptionCol) {
                        $updateData['description'] = $description;
                    }
                    if ($hasStatusCol) {
                        $updateData['status'] = $status;
                    }

                    $oldOpening = (float) $existing->opening_stock;
                    $mainStock = MainStock::firstOrCreate(
                        ['item_id' => $existing->id],
                        ['quantity' => 0]
                    );
                    $oldMain = (float) $mainStock->quantity;

                    $openingChanged = $hasOpeningStockCol && (abs($openingStock - $oldOpening) > 0.0001);
                    $mainChanged = $hasMainStockCol && (abs($csvMainStock - $oldMain) > 0.0001);

                    if ($openingChanged) {
                        $updateData['opening_stock'] = $openingStock;

                        $openingTx = StockTransaction::where('item_id', $existing->id)
                            ->where('transaction_type', 'opening')
                            ->first();

                        if ($openingStock > 0) {
                            $unitPriceForTx = $hasPurchasePriceCol ? $purchasePrice : $existing->purchase_price;
                            if ($openingTx) {
                                $openingTx->update([
                                    'quantity' => $openingStock,
                                    'unit_price' => $unitPriceForTx,
                                ]);
                            } else {
                                StockTransaction::create([
                                    'transaction_type' => 'opening',
                                    'date' => now()->toDateString(),
                                    'item_id' => $existing->id,
                                    'quantity' => $openingStock,
                                    'unit_price' => $unitPriceForTx,
                                    'supplier' => 'CSV Import',
                                    'remarks' => 'Updated opening balance via CSV import',
                                    'created_by' => Auth::id(),
                                ]);
                            }
                        } elseif ($openingTx) {
                            $openingTx->delete();
                        }
                    }

                    // Update Main Stock: prioritize explicit Current Main Stock edit; otherwise apply opening stock delta
                    if ($mainChanged) {
                        $mainStock->update(['quantity' => $csvMainStock]);
                    } elseif ($openingChanged) {
                        $openingDiff = $openingStock - $oldOpening;
                        $mainStock->update(['quantity' => max(0.0, $oldMain + $openingDiff)]);
                    }

                    $existing->update($updateData);
                    $updatedCount++;
                } else {
                    $item = Item::create([
                        'item_name' => $itemName,
                        'item_code' => $itemCode,
                        'opening_stock' => $openingStock,
                        'purchase_price' => $purchasePrice,
                        'sales_price' => $salesPrice,
                        'description' => $description ?? '',
                        'status' => $status,
                    ]);

                    $initialMainQty = ($hasMainStockCol && $csvMainStock > 0) ? $csvMainStock : $openingStock;

                    MainStock::create([
                        'item_id' => $item->id,
                        'quantity' => $initialMainQty,
                    ]);

                    if ($openingStock > 0) {
                        StockTransaction::create([
                            'transaction_type' => 'opening',
                            'date' => now()->toDateString(),
                            'item_id' => $item->id,
                            'quantity' => $openingStock,
                            'unit_price' => $purchasePrice,
                            'supplier' => 'CSV Import',
                            'remarks' => 'Imported opening balance',
                            'created_by' => Auth::id(),
                        ]);
                    }
                    $createdCount++;
                }
            }

            fclose($handle);
            DB::commit();

            $totalImported = $createdCount + $updatedCount;
            ActivityLogService::log('IMPORT_ITEMS', "Super Admin imported CSV: {$createdCount} created, {$updatedCount} updated, {$skippedCount} skipped.");

            return redirect()->route('items.index')
                ->with('success', "CSV Import completed: {$createdCount} new item(s) created, {$updatedCount} existing item(s) updated ({$skippedCount} invalid rows skipped).");
        } catch (Exception $e) {
            DB::rollBack();
            if ($handle) fclose($handle);
            return back()->with('error', 'CSV Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Download Sample CSV for Item Import
     */
    public function downloadSampleCsv()
    {
        $filename = "item_import_sample.csv";
        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['item_name', 'item_code', 'opening_stock', 'purchase_price', 'sales_price', 'description', 'status']);
            fputcsv($file, ['HDMI Cable 1.5m Gold', 'ITM-HDMI-01', '50', '120.00', '250.00', 'High speed 4K HDMI cable 1.5m', 'active']);
            fputcsv($file, ['12V 1.5A Power Adapter', 'ITM-PWR-02', '100', '180.00', '350.00', 'Set top box power supply unit', 'active']);
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
