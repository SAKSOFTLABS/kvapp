<?php

namespace App\Http\Controllers;

use App\Models\SetTopBox;
use App\Models\Operator;
use App\Models\BoxModel;
use App\Models\CheckinVoucher;
use App\Models\CheckinVoucherItem;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Exception;

class StbCheckInController extends Controller
{
    /**
     * Self-healing schema check for set_top_boxes.is_temporary column
     * (ensures compatibility even if production deploys via FTP before migrations run).
     */
    private function ensureIsTemporaryColumnExists(): bool
    {
        try {
            if (Schema::hasTable('set_top_boxes') && !Schema::hasColumn('set_top_boxes', 'is_temporary')) {
                Schema::table('set_top_boxes', function (Blueprint $table) {
                    $table->boolean('is_temporary')->default(false)->after('barcode_number')->index();
                });
            }
            return Schema::hasColumn('set_top_boxes', 'is_temporary');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Atomically generate the next sequential temporary barcode (T001, T002, T003...).
     * Concurrency-safe across simultaneous users via InnoDB row locking on settings.
     */
    public function generateTempCode(Request $request)
    {
        try {
            $result = DB::transaction(function () {
                // Ensure the persistent counter row exists without failing on race condition
                DB::table('settings')->insertOrIgnore([
                    'key' => 'temp_barcode_counter',
                    'value' => '0',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Acquire exclusive row-level lock so simultaneous requests serialize cleanly
                $row = DB::table('settings')
                    ->where('key', 'temp_barcode_counter')
                    ->lockForUpdate()
                    ->first();

                $counter = (int) ($row->value ?? 0);

                // Find next sequential T### code that does not already exist anywhere
                do {
                    $counter++;
                    $code = 'T' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT);
                    $existsInBoxes = SetTopBox::where('barcode_number', $code)->exists();
                    $existsInVoucherItems = CheckinVoucherItem::where('barcode_number', $code)->exists();
                } while ($existsInBoxes || $existsInVoucherItems);

                // Persist incremented counter before releasing the lock
                DB::table('settings')
                    ->where('key', 'temp_barcode_counter')
                    ->update([
                        'value' => (string) $counter,
                        'updated_at' => now(),
                    ]);

                return [
                    'barcode' => $code,
                    'sequence' => $counter,
                ];
            }, 5);

            return response()->json([
                'success' => true,
                'barcode' => $result['barcode'],
                'sequence' => $result['sequence'],
                'is_temporary' => true,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate temporary barcode: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Keep persistent counter synchronized if a temporary code was entered directly.
     */
    private function syncTempCounterIfHigher(string $barcode): void
    {
        if (!preg_match('/^T(\d+)$/i', trim($barcode), $matches)) {
            return;
        }

        $num = (int) $matches[1];
        if ($num <= 0) {
            return;
        }

        DB::table('settings')->insertOrIgnore([
            'key' => 'temp_barcode_counter',
            'value' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('settings')
            ->where('key', 'temp_barcode_counter')
            ->lockForUpdate()
            ->first();

        $current = (int) ($row->value ?? 0);
        if ($num > $current) {
            DB::table('settings')
                ->where('key', 'temp_barcode_counter')
                ->update([
                    'value' => (string) $num,
                    'updated_at' => now(),
                ]);
        }
    }
    public function index(Request $request)
    {
        $operators = Operator::where('status', 'active')->orderBy('operator_name')->get();
        $boxModels = BoxModel::where('status', 'active')->orderBy('model_name')->get();

        // Auto-generate next Voucher Code e.g. CHK-YYYYMMDD-0001
        $nextVoucherNumber = $this->generateVoucherNumber();

        // Recent Vouchers Query
        $query = CheckinVoucher::with(['operator', 'creator', 'items.setTopBox']);

        if ($request->filled('operator_id')) {
            $query->where('operator_id', $request->operator_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('voucher_number', 'like', "%{$search}%")
                  ->orWhere('remarks', 'like', "%{$search}%")
                  ->orWhereHas('operator', function ($oq) use ($search) {
                      $oq->where('operator_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('items', function ($iq) use ($search) {
                      $iq->where('barcode_number', 'like', "%{$search}%");
                  });
            });
        }

        $vouchers = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return view('transactions.stb_checkin', compact('operators', 'boxModels', 'nextVoucherNumber', 'vouchers'));
    }

    public function lookupBarcode(Request $request)
    {
        $barcode = trim($request->get('barcode', ''));

        if (empty($barcode)) {
            return response()->json(['success' => false, 'message' => 'Barcode cannot be empty']);
        }

        $box = SetTopBox::with(['boxModel', 'operator'])->where('barcode_number', $barcode)->first();

        if ($box) {
            $checkinStatus = $this->checkReserviceStatus($box->id, now()->toDateString());
            $isReservice = ($checkinStatus === 'reservice');

            $statusLabel = $isReservice ? 'Reservice (< 30 Days)' : $box->status_label;
            $badgeClass = $isReservice ? 'bg-danger text-white border border-danger fw-bold' : $box->status_badge_class;

            return response()->json([
                'success' => true,
                'found' => true,
                'box' => [
                    'id' => $box->id,
                    'barcode_number' => $box->barcode_number,
                    'box_name' => $box->box_name,
                    'operator_id' => $box->operator_id,
                    'operator_name' => $box->operator ? $box->operator->operator_name : 'Unassigned',
                    'stb_status' => $isReservice ? 'reservice' : $box->stb_status,
                    'status_label' => $statusLabel,
                    'status_badge_class' => $badgeClass,
                    'is_delivered' => $box->isDelivered(),
                    'is_temporary' => $box->isTemporaryBarcode(),
                ]
            ]);
        }

        return response()->json([
            'success' => true,
            'found' => false,
            'barcode' => $barcode,
            'is_temporary' => SetTopBox::matchesTemporaryPattern($barcode),
            'message' => "Barcode {$barcode} is not found in database."
        ]);
    }

    public function quickRegister(Request $request)
    {
        $hasIsTempCol = $this->ensureIsTemporaryColumnExists();

        $validated = $request->validate([
            'box_model_id' => 'required|exists:box_models,id',
            'barcode_number' => 'required|string|max:100|unique:set_top_boxes,barcode_number',
            'remarks' => 'nullable|string',
            'is_temporary' => 'nullable|boolean',
        ]);

        $barcode = trim($validated['barcode_number']);
        $isTemp = (bool) ($validated['is_temporary'] ?? SetTopBox::matchesTemporaryPattern($barcode));
        if ($isTemp) {
            $barcode = strtoupper($barcode);
        }

        $boxModel = BoxModel::find($validated['box_model_id']);

        $createData = [
            'box_model_id' => $validated['box_model_id'],
            'box_name' => $boxModel ? $boxModel->model_name : 'Unknown Model',
            'barcode_number' => $barcode,
            'stb_status' => 'complaint', // Default for Check-in
            'remarks' => $validated['remarks'] ?? null,
            'status' => 'active',
        ];
        if ($hasIsTempCol) {
            $createData['is_temporary'] = $isTemp;
        }

        $box = DB::transaction(function () use ($createData, $isTemp, $barcode) {
            $created = SetTopBox::create($createData);
            if ($isTemp) {
                $this->syncTempCounterIfHigher($barcode);
            }
            return $created;
        });

        ActivityLogService::log('QUICK_REGISTER_STB', "Registered new STB Box {$box->barcode_number} ({$box->box_name}) during check-in intake");

        return response()->json([
            'success' => true,
            'message' => "STB {$box->barcode_number} registered successfully!",
            'box' => [
                'id' => $box->id,
                'barcode_number' => $box->barcode_number,
                'box_name' => $box->box_name,
                'stb_status' => $box->stb_status,
                'status_label' => $box->status_label,
                'status_badge_class' => $box->status_badge_class,
                'is_temporary' => $box->isTemporaryBarcode(),
            ]
        ]);
    }

    public function storeVoucher(Request $request)
    {
        $hasIsTempCol = $this->ensureIsTemporaryColumnExists();

        $validated = $request->validate([
            'voucher_number' => 'required|string|max:100|unique:checkin_vouchers,voucher_number',
            'checkin_date' => 'required|date',
            'operator_id' => 'required|exists:operators,id',
            'remarks' => 'nullable|string',
            'box_ids' => 'nullable|array',
            'box_ids.*' => 'required|integer|exists:set_top_boxes,id',
            'temp_boxes' => 'nullable|array',
            'temp_boxes.*.barcode_number' => 'required|string|max:100',
            'temp_boxes.*.box_model_id' => 'required|integer|exists:box_models,id',
            'temp_boxes.*.remarks' => 'nullable|string',
        ]);

        $regularBoxIds = array_values(array_unique(array_map('intval', $validated['box_ids'] ?? [])));
        $tempBoxesInput = $validated['temp_boxes'] ?? [];

        if (count($regularBoxIds) === 0 && count($tempBoxesInput) === 0) {
            return back()->withInput()->with('error', 'Please add at least one STB box (scanned or temporary) before saving the check-in voucher.');
        }

        $hasVoucherItemStatusCol = Schema::hasColumn('checkin_voucher_items', 'stb_status');

        DB::beginTransaction();
        try {
            $operator = Operator::findOrFail($validated['operator_id']);

            $voucher = CheckinVoucher::create([
                'voucher_number' => $validated['voucher_number'],
                'checkin_date' => $validated['checkin_date'],
                'operator_id' => $validated['operator_id'],
                'total_boxes' => 0,
                'remarks' => $validated['remarks'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $processedBoxIds = [];
            $processedBarcodes = [];
            $createdTempCount = 0;

            // 1. Attach existing regular / previously registered STBs
            foreach ($regularBoxIds as $boxId) {
                $box = SetTopBox::findOrFail($boxId);
                $normalizedBarcode = strtoupper(trim($box->barcode_number));

                if (in_array($box->id, $processedBoxIds, true) || in_array($normalizedBarcode, $processedBarcodes, true)) {
                    continue;
                }

                $stbStatus = $this->checkReserviceStatus($box->id, $validated['checkin_date']);

                $box->operator_id = $operator->id;
                $box->stb_status = $stbStatus;
                $box->save();

                $itemData = [
                    'checkin_voucher_id' => $voucher->id,
                    'set_top_box_id' => $box->id,
                    'barcode_number' => $box->barcode_number,
                ];
                if ($hasVoucherItemStatusCol) {
                    $itemData['stb_status'] = $stbStatus;
                }
                CheckinVoucherItem::create($itemData);

                $processedBoxIds[] = $box->id;
                $processedBarcodes[] = $normalizedBarcode;
            }

            // 2. Automatically create & link Temporary Barcode STB items upon voucher submission
            foreach ($tempBoxesInput as $tempEntry) {
                $barcode = strtoupper(trim((string) ($tempEntry['barcode_number'] ?? '')));
                if ($barcode === '' || in_array($barcode, $processedBarcodes, true)) {
                    continue;
                }

                $boxModel = BoxModel::findOrFail($tempEntry['box_model_id']);

                // Duplicate-safe lookup: never create duplicate STB item records
                $box = SetTopBox::where('barcode_number', $barcode)->lockForUpdate()->first();
                if (!$box) {
                    $createData = [
                        'box_model_id' => $boxModel->id,
                        'operator_id' => $operator->id,
                        'box_name' => $boxModel->model_name,
                        'barcode_number' => $barcode,
                        'stb_status' => 'complaint',
                        'remarks' => isset($tempEntry['remarks']) && trim($tempEntry['remarks']) !== '' ? trim($tempEntry['remarks']) : null,
                        'status' => 'active',
                    ];
                    if ($hasIsTempCol) {
                        $createData['is_temporary'] = true;
                    }
                    $box = SetTopBox::create($createData);
                    $this->syncTempCounterIfHigher($barcode);
                    $createdTempCount++;
                } else {
                    if (in_array($box->id, $processedBoxIds, true)) {
                        continue;
                    }
                    $box->operator_id = $operator->id;
                    $box->stb_status = $this->checkReserviceStatus($box->id, $validated['checkin_date']);
                    $box->save();
                }

                $stbStatus = $box->stb_status;

                $itemData = [
                    'checkin_voucher_id' => $voucher->id,
                    'set_top_box_id' => $box->id,
                    'barcode_number' => $box->barcode_number,
                ];
                if ($hasVoucherItemStatusCol) {
                    $itemData['stb_status'] = $stbStatus;
                }
                CheckinVoucherItem::create($itemData);

                $processedBoxIds[] = $box->id;
                $processedBarcodes[] = $barcode;
            }

            if (count($processedBoxIds) === 0) {
                throw new Exception('No valid STB boxes were found to save in this voucher.');
            }

            $voucher->total_boxes = count($processedBoxIds);
            $voucher->save();

            DB::commit();

            $tempLogSuffix = $createdTempCount > 0 ? " (including {$createdTempCount} newly created temporary barcode STB item(s))" : '';
            ActivityLogService::log('STB_CHECKIN_VOUCHER', "Created STB Check-In Voucher {$voucher->voucher_number} for Operator '{$operator->operator_name}' with {$voucher->total_boxes} boxes{$tempLogSuffix}");

            return redirect()->route('stb-checkin.index')
                ->with('success', "Check-In Voucher {$voucher->voucher_number} saved successfully! {$voucher->total_boxes} boxes checked in under {$operator->operator_name}{$tempLogSuffix}.");
        } catch (Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to save check-in voucher: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        $voucher = CheckinVoucher::with(['operator', 'creator', 'items.setTopBox.boxModel'])->findOrFail($id);
        return view('transactions.show_checkin_voucher', compact('voucher'));
    }

    public function edit($id)
    {
        $voucher = CheckinVoucher::with(['operator', 'items.setTopBox.boxModel'])->findOrFail($id);
        $operators = Operator::where('status', 'active')->orderBy('operator_name')->get();
        $boxModels = BoxModel::where('status', 'active')->orderBy('model_name')->get();

        return view('transactions.edit_checkin_voucher', compact('voucher', 'operators', 'boxModels'));
    }

    public function update(Request $request, $id)
    {
        $hasIsTempCol = $this->ensureIsTemporaryColumnExists();
        $voucher = CheckinVoucher::findOrFail($id);

        $validated = $request->validate([
            'checkin_date' => 'required|date',
            'operator_id' => 'required|exists:operators,id',
            'remarks' => 'nullable|string',
            'box_ids' => 'nullable|array',
            'box_ids.*' => 'required|integer|exists:set_top_boxes,id',
            'temp_boxes' => 'nullable|array',
            'temp_boxes.*.barcode_number' => 'required|string|max:100',
            'temp_boxes.*.box_model_id' => 'required|integer|exists:box_models,id',
            'temp_boxes.*.remarks' => 'nullable|string',
        ]);

        $regularBoxIds = array_values(array_unique(array_map('intval', $validated['box_ids'] ?? [])));
        $tempBoxesInput = $validated['temp_boxes'] ?? [];

        if (count($regularBoxIds) === 0 && count($tempBoxesInput) === 0) {
            return back()->withInput()->with('error', 'Please keep or add at least one STB box in the voucher.');
        }

        $hasVoucherItemStatusCol = Schema::hasColumn('checkin_voucher_items', 'stb_status');

        DB::beginTransaction();
        try {
            $operator = Operator::findOrFail($validated['operator_id']);

            // Sync Voucher Items cleanly
            CheckinVoucherItem::where('checkin_voucher_id', $voucher->id)->delete();

            $processedBoxIds = [];
            $processedBarcodes = [];
            $createdTempCount = 0;

            foreach ($regularBoxIds as $boxId) {
                $box = SetTopBox::findOrFail($boxId);
                $normalizedBarcode = strtoupper(trim($box->barcode_number));

                if (in_array($box->id, $processedBoxIds, true) || in_array($normalizedBarcode, $processedBarcodes, true)) {
                    continue;
                }

                $stbStatus = $this->checkReserviceStatus($box->id, $validated['checkin_date']);

                $box->operator_id = $operator->id;
                $box->stb_status = $stbStatus;
                $box->save();

                $itemData = [
                    'checkin_voucher_id' => $voucher->id,
                    'set_top_box_id' => $box->id,
                    'barcode_number' => $box->barcode_number,
                ];
                if ($hasVoucherItemStatusCol) {
                    $itemData['stb_status'] = $stbStatus;
                }
                CheckinVoucherItem::create($itemData);

                $processedBoxIds[] = $box->id;
                $processedBarcodes[] = $normalizedBarcode;
            }

            foreach ($tempBoxesInput as $tempEntry) {
                $barcode = strtoupper(trim((string) ($tempEntry['barcode_number'] ?? '')));
                if ($barcode === '' || in_array($barcode, $processedBarcodes, true)) {
                    continue;
                }

                $boxModel = BoxModel::findOrFail($tempEntry['box_model_id']);

                // Duplicate-safe: reuse existing record if already saved previously
                $box = SetTopBox::where('barcode_number', $barcode)->lockForUpdate()->first();
                if (!$box) {
                    $createData = [
                        'box_model_id' => $boxModel->id,
                        'operator_id' => $operator->id,
                        'box_name' => $boxModel->model_name,
                        'barcode_number' => $barcode,
                        'stb_status' => 'complaint',
                        'remarks' => isset($tempEntry['remarks']) && trim($tempEntry['remarks']) !== '' ? trim($tempEntry['remarks']) : null,
                        'status' => 'active',
                    ];
                    if ($hasIsTempCol) {
                        $createData['is_temporary'] = true;
                    }
                    $box = SetTopBox::create($createData);
                    $this->syncTempCounterIfHigher($barcode);
                    $createdTempCount++;
                } else {
                    if (in_array($box->id, $processedBoxIds, true)) {
                        continue;
                    }
                    $box->operator_id = $operator->id;
                    $box->stb_status = $this->checkReserviceStatus($box->id, $validated['checkin_date']);
                    $box->save();
                }

                $itemData = [
                    'checkin_voucher_id' => $voucher->id,
                    'set_top_box_id' => $box->id,
                    'barcode_number' => $box->barcode_number,
                ];
                if ($hasVoucherItemStatusCol) {
                    $itemData['stb_status'] = $box->stb_status;
                }
                CheckinVoucherItem::create($itemData);

                $processedBoxIds[] = $box->id;
                $processedBarcodes[] = $barcode;
            }

            if (count($processedBoxIds) === 0) {
                throw new Exception('No valid STB boxes found to update in this voucher.');
            }

            $voucher->update([
                'checkin_date' => $validated['checkin_date'],
                'operator_id' => $validated['operator_id'],
                'total_boxes' => count($processedBoxIds),
                'remarks' => $validated['remarks'] ?? null,
            ]);

            DB::commit();

            $tempLogSuffix = $createdTempCount > 0 ? " (including {$createdTempCount} newly created temporary barcode STB item(s))" : '';
            ActivityLogService::log('UPDATE_STB_CHECKIN_VOUCHER', "Updated STB Check-In Voucher {$voucher->voucher_number}{$tempLogSuffix}");

            return redirect()->route('stb-checkin.index')
                ->with('success', "Check-In Voucher {$voucher->voucher_number} updated successfully{$tempLogSuffix}!");
        } catch (Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to update check-in voucher: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $voucher = CheckinVoucher::findOrFail($id);

        DB::transaction(function () use ($voucher) {
            CheckinVoucherItem::where('checkin_voucher_id', $voucher->id)->delete();
            $voucher->delete();
            ActivityLogService::log('DELETE_STB_CHECKIN_VOUCHER', "Deleted Check-In Voucher {$voucher->voucher_number}");
        });

        return redirect()->route('stb-checkin.index')
            ->with('success', "Check-In Voucher deleted successfully.");
    }

    public function printVoucher($id)
    {
        $voucher = CheckinVoucher::with(['operator', 'creator', 'items.setTopBox.boxModel'])->findOrFail($id);
        return view('transactions.print_checkin_voucher', compact('voucher'));
    }

    public function printItems($id)
    {
        $voucher = CheckinVoucher::with(['operator', 'creator', 'items.setTopBox.boxModel'])->findOrFail($id);
        return view('transactions.print_checkin_items', compact('voucher'));
    }

    private function checkReserviceStatus($boxId, $checkinDate)
    {
        $latestCheckoutDate = DB::table('checkout_voucher_items')
            ->join('checkout_vouchers', 'checkout_voucher_items.checkout_voucher_id', '=', 'checkout_vouchers.id')
            ->where('checkout_voucher_items.set_top_box_id', $boxId)
            ->max('checkout_vouchers.checkout_date');

        if ($latestCheckoutDate) {
            $diffDays = \Carbon\Carbon::parse($latestCheckoutDate)->diffInDays(\Carbon\Carbon::parse($checkinDate), false);
            if ($diffDays >= 0 && $diffDays <= 30) {
                return 'reservice';
            }
        }

        return 'complaint';
    }

    private function generateVoucherNumber()
    {
        $datePrefix = 'CHK-' . date('Ymd') . '-';
        $latest = CheckinVoucher::where('voucher_number', 'like', $datePrefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        if ($latest) {
            $num = (int) substr($latest->voucher_number, -4);
            $next = str_pad($num + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $next = '0001';
        }

        return $datePrefix . $next;
    }
}
