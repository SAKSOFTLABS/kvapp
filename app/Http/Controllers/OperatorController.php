<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Models\SetTopBox;
use App\Models\BoxModel;
use App\Models\CheckinVoucher;
use App\Models\CheckinVoucherItem;
use App\Models\CheckoutVoucher;
use App\Models\CheckoutVoucherItem;
use App\Models\ServiceTransaction;
use App\Models\QcCheck;
use App\Services\ActivityLogService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Exception;

class OperatorController extends Controller
{
    public function index(Request $request)
    {
        $query = Operator::withCount(['boxes', 'boxes as complaint_boxes_count' => function ($q) {
            $q->where('stb_status', 'complaint');
        }, 'boxes as tested_ok_boxes_count' => function ($q) {
            $q->where('stb_status', 'tested_ok');
        }]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('operator_name', 'like', "%{$search}%")
                  ->orWhere('operator_code', 'like', "%{$search}%")
                  ->orWhere('contact_person', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        $operators = $query->orderBy('operator_name')->paginate(15)->withQueryString();

        return view('master.operators.index', compact('operators'));
    }

    /**
     * Display dedicated Cable Operator Profile & Complete STB Box History Dashboard
     */
    public function show(Request $request, $id)
    {
        $operator = Operator::findOrFail($id);

        // 1. Collect all unique STB Box IDs associated with this operator (direct assignment + check-in + check-out vouchers)
        $directBoxIds = SetTopBox::where('operator_id', $operator->id)->pluck('id')->all();

        $checkinBoxIds = DB::table('checkin_voucher_items')
            ->join('checkin_vouchers', 'checkin_voucher_items.checkin_voucher_id', '=', 'checkin_vouchers.id')
            ->where('checkin_vouchers.operator_id', $operator->id)
            ->distinct()
            ->pluck('checkin_voucher_items.set_top_box_id')
            ->all();

        $checkoutBoxIds = DB::table('checkout_voucher_items')
            ->join('checkout_vouchers', 'checkout_voucher_items.checkout_voucher_id', '=', 'checkout_vouchers.id')
            ->where('checkout_vouchers.operator_id', $operator->id)
            ->distinct()
            ->pluck('checkout_voucher_items.set_top_box_id')
            ->all();

        $operatorBoxIds = array_values(array_unique(array_map('intval', array_merge($directBoxIds, $checkinBoxIds, $checkoutBoxIds))));

        // 2. Batch-load all boxes and their complete lifecycle transaction histories (zero N+1)
        $boxes = empty($operatorBoxIds)
            ? collect()
            : SetTopBox::with(['boxModel', 'operator'])
                ->whereIn('id', $operatorBoxIds)
                ->get();

        $hasCheckinItemStatus = Schema::hasColumn('checkin_voucher_items', 'stb_status');
        $hasCheckoutItemStatus = Schema::hasColumn('checkout_voucher_items', 'stb_status');

        $allCheckinsByBox = empty($operatorBoxIds)
            ? collect()
            : DB::table('checkin_voucher_items')
                ->join('checkin_vouchers', 'checkin_voucher_items.checkin_voucher_id', '=', 'checkin_vouchers.id')
                ->leftJoin('users', 'checkin_vouchers.created_by', '=', 'users.id')
                ->whereIn('checkin_voucher_items.set_top_box_id', $operatorBoxIds)
                ->select(
                    'checkin_voucher_items.id as item_id',
                    'checkin_voucher_items.set_top_box_id',
                    $hasCheckinItemStatus ? 'checkin_voucher_items.stb_status as item_status' : DB::raw('NULL as item_status'),
                    'checkin_voucher_items.created_at as item_created_at',
                    'checkin_vouchers.id as voucher_id',
                    'checkin_vouchers.voucher_number',
                    'checkin_vouchers.checkin_date',
                    'checkin_vouchers.operator_id',
                    'checkin_vouchers.remarks as voucher_remarks',
                    'users.name as created_by_name'
                )
                ->orderBy('checkin_vouchers.checkin_date', 'desc')
                ->orderBy('checkin_voucher_items.id', 'desc')
                ->get()
                ->groupBy('set_top_box_id');

        $allCheckoutsByBox = empty($operatorBoxIds)
            ? collect()
            : DB::table('checkout_voucher_items')
                ->join('checkout_vouchers', 'checkout_voucher_items.checkout_voucher_id', '=', 'checkout_vouchers.id')
                ->leftJoin('users', 'checkout_vouchers.created_by', '=', 'users.id')
                ->whereIn('checkout_voucher_items.set_top_box_id', $operatorBoxIds)
                ->select(
                    'checkout_voucher_items.id as item_id',
                    'checkout_voucher_items.set_top_box_id',
                    $hasCheckoutItemStatus ? 'checkout_voucher_items.stb_status as item_status' : DB::raw('NULL as item_status'),
                    'checkout_voucher_items.created_at as item_created_at',
                    'checkout_vouchers.id as voucher_id',
                    'checkout_vouchers.voucher_number',
                    'checkout_vouchers.checkout_date',
                    'checkout_vouchers.operator_id',
                    'checkout_vouchers.remarks as voucher_remarks',
                    'users.name as created_by_name'
                )
                ->orderBy('checkout_vouchers.checkout_date', 'desc')
                ->orderBy('checkout_voucher_items.id', 'desc')
                ->get()
                ->groupBy('set_top_box_id');

        $servicesByBox = empty($operatorBoxIds)
            ? collect()
            : ServiceTransaction::with(['technician', 'creator', 'items.item'])
                ->whereIn('set_top_box_id', $operatorBoxIds)
                ->orderBy('service_date', 'desc')
                ->orderBy('id', 'desc')
                ->get()
                ->groupBy('set_top_box_id');

        $qcByBox = empty($operatorBoxIds)
            ? collect()
            : QcCheck::with('inspector')
                ->whereIn('set_top_box_id', $operatorBoxIds)
                ->orderBy('qc_date', 'desc')
                ->orderBy('id', 'desc')
                ->get()
                ->groupBy('set_top_box_id');

        // Voucher-level totals for this operator
        $totalCheckinVouchers = CheckinVoucher::where('operator_id', $operator->id)->count();
        $totalCheckoutVouchers = CheckoutVoucher::where('operator_id', $operator->id)->count();

        // 3. Build enriched per-box lifecycle records & accurate unique-box statistics
        $stats = [
            'total_boxes' => $boxes->count(),
            'total_service_boxes' => 0,
            'total_service_transactions' => 0,
            'service_completed' => 0,
            'currently_in_house' => 0,
            'checked_in_boxes' => 0,
            'total_checkin_entries' => 0,
            'checked_out_boxes' => 0,
            'currently_delivered_boxes' => 0,
            'total_checkout_entries' => 0,
            'dead_boxes' => 0,
            'dead_boxes_office' => 0,
            'dead_boxes_operator' => 0,
            'dead_office_flash' => 0,
            'dead_office_software' => 0,
            'dead_operator_flash' => 0,
            'dead_operator_software' => 0,
            'flash_boxes' => 0,
            'software_issue_boxes' => 0,
            'sent_to_pud' => 0,
            'currently_at_pud' => 0,
            'qc_passed_boxes' => 0,
            'qc_failed_boxes' => 0,
            'total_qc_checks' => 0,
            'total_checkin_vouchers' => $totalCheckinVouchers,
            'total_checkout_vouchers' => $totalCheckoutVouchers,
        ];

        $statusCounts = [];
        $modelCounts = [];
        $enrichedBoxes = collect();

        foreach ($boxes as $box) {
            $boxCheckinsAll = $allCheckinsByBox->get($box->id, collect());
            $boxCheckoutsAll = $allCheckoutsByBox->get($box->id, collect());

            $opCheckins = $boxCheckinsAll->where('operator_id', $operator->id)->values();
            $opCheckouts = $boxCheckoutsAll->where('operator_id', $operator->id)->values();

            $latestCheckin = $opCheckins->first() ?? $boxCheckinsAll->first();
            $latestCheckout = $opCheckouts->first() ?? $boxCheckoutsAll->first();

            // Determine accurate current Delivered / In-House status using latest global movement
            $globalLatestCheckin = $boxCheckinsAll->first();
            $globalLatestCheckout = $boxCheckoutsAll->first();
            $isCurrentlyDelivered = false;

            if ($box->stb_status === 'delivered') {
                $isCurrentlyDelivered = true;
            } elseif ($globalLatestCheckout) {
                if (!$globalLatestCheckin) {
                    $isCurrentlyDelivered = true;
                } else {
                    $coDate = (string) $globalLatestCheckout->checkout_date;
                    $ciDate = (string) $globalLatestCheckin->checkin_date;
                    if ($coDate > $ciDate) {
                        $isCurrentlyDelivered = true;
                    } elseif ($coDate === $ciDate) {
                        $coTs = $globalLatestCheckout->item_created_at ? Carbon::parse($globalLatestCheckout->item_created_at)->timestamp : 0;
                        $ciTs = $globalLatestCheckin->item_created_at ? Carbon::parse($globalLatestCheckin->item_created_at)->timestamp : 0;
                        if ($coTs !== $ciTs) {
                            $isCurrentlyDelivered = $coTs > $ciTs;
                        } else {
                            $isCurrentlyDelivered = $globalLatestCheckout->item_id > $globalLatestCheckin->item_id;
                        }
                    }
                }
            }

            $boxServices = $servicesByBox->get($box->id, collect());
            $boxQcs = $qcByBox->get($box->id, collect());

            $serviceCount = $boxServices->count();
            $qcCount = $boxQcs->count();
            $latestService = $boxServices->first();
            $latestQc = $boxQcs->first();

            // Service classification helpers (preserving full historical records)
            $hasCompletedService = in_array($box->stb_status, ['service_done', 'tested_ok'], true);
            $everSentToPud = ($box->stb_status === 'send_to_pud');
            $everFlash = ($box->stb_status === 'flash');
            $everSoftwareIssue = ($box->stb_status === 'software_issue');

            foreach ($boxServices as $srv) {
                $rem = (string) ($srv->remarks ?? '');
                if (str_contains($rem, '[SENT TO PUD')) {
                    $everSentToPud = true;
                } elseif (str_contains($rem, '[FLASH')) {
                    $everFlash = true;
                } elseif (str_contains($rem, '[SOFTWARE ISSUE')) {
                    $everSoftwareIssue = true;
                } else {
                    $hasCompletedService = true;
                }
            }

            $hasQcPassed = false;
            $hasQcFailed = false;
            foreach ($boxQcs as $qc) {
                if ($qc->qc_status === 'tested_ok') {
                    $hasQcPassed = true;
                    $hasCompletedService = true;
                } elseif ($qc->qc_status === 'complaint') {
                    $hasQcFailed = true;
                } elseif ($qc->qc_status === 'flash') {
                    $everFlash = true;
                }
            }

            // Determine Dead Box status & exact Dead Box Date from transaction records
            $deadBoxDate = null;
            foreach ($boxServices as $srv) {
                $rem = (string) ($srv->remarks ?? '');
                if (str_contains($rem, '[FLASH') || str_contains($rem, '[SOFTWARE ISSUE')) {
                    $deadBoxDate = $srv->service_date;
                    break;
                }
            }
            foreach ($boxQcs as $qc) {
                if ($qc->qc_status === 'flash') {
                    if (!$deadBoxDate || (string) $qc->qc_date > (string) $deadBoxDate) {
                        $deadBoxDate = $qc->qc_date;
                    }
                    break;
                }
            }

            $latestCheckinDateStr = $globalLatestCheckin ? (string) $globalLatestCheckin->checkin_date : null;
            $latestQcMarkedFlash = $latestQc
                && $latestQc->qc_status === 'flash'
                && !in_array($box->stb_status, ['tested_ok', 'service_done', 'complaint', 'reservice'], true)
                && (!$latestCheckinDateStr || (string) $latestQc->qc_date >= $latestCheckinDateStr);

            $isDeadBox = in_array($box->stb_status, ['flash', 'software_issue'], true) || $latestQcMarkedFlash;
            if ($isDeadBox && !$deadBoxDate) {
                $deadBoxDate = $box->updated_at
                    ? Carbon::parse($box->updated_at)->toDateString()
                    : ($box->created_at ? Carbon::parse($box->created_at)->toDateString() : null);
            }

            // Classify unique Dead Box into mutually exclusive Office vs Operator Handle categories
            $deadCategory = null; // null | 'office' | 'operator'
            if ($isDeadBox) {
                $isSoftwareDead = ($box->stb_status === 'software_issue') || ($everSoftwareIssue && $box->stb_status !== 'flash');
                if ($isCurrentlyDelivered) {
                    $deadCategory = 'operator';
                    $stats['dead_boxes_operator']++;
                    if ($isSoftwareDead) {
                        $stats['dead_operator_software']++;
                    } else {
                        $stats['dead_operator_flash']++;
                    }
                } else {
                    $deadCategory = 'office';
                    $stats['dead_boxes_office']++;
                    if ($isSoftwareDead) {
                        $stats['dead_office_software']++;
                    } else {
                        $stats['dead_office_flash']++;
                    }
                }
                $stats['dead_boxes'] = $stats['dead_boxes_office'] + $stats['dead_boxes_operator'];
                if ($isSoftwareDead) {
                    $stats['software_issue_boxes']++;
                } else {
                    $stats['flash_boxes']++;
                }
            }

            // Accumulate unique-box stats
            if ($serviceCount > 0) {
                $stats['total_service_boxes']++;
                $stats['total_service_transactions'] += $serviceCount;
            }
            if ($hasCompletedService) {
                $stats['service_completed']++;
            }
            if ($isCurrentlyDelivered) {
                $stats['currently_delivered_boxes']++;
            } else {
                $stats['currently_in_house']++;
            }
            if ($opCheckins->count() > 0) {
                $stats['checked_in_boxes']++;
                $stats['total_checkin_entries'] += $opCheckins->count();
            }
            if ($opCheckouts->count() > 0 || $isCurrentlyDelivered) {
                $stats['checked_out_boxes']++;
                $stats['total_checkout_entries'] += $opCheckouts->count();
            }
            if ($everSentToPud) {
                $stats['sent_to_pud']++;
            }
            if ($box->stb_status === 'send_to_pud' && !$isCurrentlyDelivered) {
                $stats['currently_at_pud']++;
            }
            if ($hasQcPassed) {
                $stats['qc_passed_boxes']++;
            }
            if ($hasQcFailed) {
                $stats['qc_failed_boxes']++;
            }
            $stats['total_qc_checks'] += $qcCount;

            // Effective current status for status-wise breakdown (every box counted once)
            $effectiveStatus = $isCurrentlyDelivered ? 'delivered' : ($box->stb_status ?: 'complaint');
            $statusCounts[$effectiveStatus] = ($statusCounts[$effectiveStatus] ?? 0) + 1;

            // Model-wise count
            $modelName = $box->boxModel ? $box->boxModel->model_name : ($box->box_name ?: 'Unknown Model');
            $modelCounts[$modelName] = ($modelCounts[$modelName] ?? 0) + 1;

            // Compute latest activity timestamp for sorting
            $activityCandidates = [];
            if ($box->updated_at) $activityCandidates[] = Carbon::parse($box->updated_at);
            if ($box->created_at) $activityCandidates[] = Carbon::parse($box->created_at);
            if ($latestCheckin) $activityCandidates[] = Carbon::parse($latestCheckin->item_created_at ?? $latestCheckin->checkin_date);
            if ($latestCheckout) $activityCandidates[] = Carbon::parse($latestCheckout->item_created_at ?? $latestCheckout->checkout_date);
            if ($latestService) $activityCandidates[] = Carbon::parse($latestService->created_at ?? $latestService->service_date);
            if ($latestQc) $activityCandidates[] = Carbon::parse($latestQc->created_at ?? $latestQc->qc_date);

            $latestActivityAt = collect($activityCandidates)->max() ?? Carbon::now();

            // Collect all relevant event dates (Y-m-d) for accurate date-range filtering
            $eventDates = [];
            if ($box->created_at) $eventDates[] = Carbon::parse($box->created_at)->toDateString();
            foreach ($opCheckins as $ci) $eventDates[] = Carbon::parse($ci->checkin_date)->toDateString();
            foreach ($opCheckouts as $co) $eventDates[] = Carbon::parse($co->checkout_date)->toDateString();
            foreach ($boxServices as $srv) $eventDates[] = Carbon::parse($srv->service_date)->toDateString();
            foreach ($boxQcs as $qc) $eventDates[] = Carbon::parse($qc->qc_date)->toDateString();
            $eventDates = array_values(array_unique($eventDates));

            // Determine latest service action label
            $latestServiceAction = null;
            if ($latestService) {
                $rem = (string) ($latestService->remarks ?? '');
                if (str_contains($rem, '[SENT TO PUD')) {
                    $latestServiceAction = 'Sent to Pudukkad';
                } elseif (str_contains($rem, '[FLASH')) {
                    $latestServiceAction = 'Flash (Dead Box)';
                } elseif (str_contains($rem, '[SOFTWARE ISSUE')) {
                    $latestServiceAction = 'Software Issue (Dead Box)';
                } else {
                    $latestServiceAction = 'Service Completed';
                }
            }

            // Build chronological lifecycle events for quick-view modal
            $timeline = [];
            $timeline[] = [
                'type' => 'REGISTER',
                'label' => 'Box Registered',
                'date' => $box->created_at ? Carbon::parse($box->created_at)->format('d M Y') : 'N/A',
                'sort_ts' => $box->created_at ? Carbon::parse($box->created_at)->timestamp : 0,
                'badge' => 'bg-secondary-subtle text-dark',
                'detail' => "Model: {$modelName}" . ($box->remarks ? " — {$box->remarks}" : ''),
            ];

            foreach ($opCheckins as $ci) {
                $ciStatus = $ci->item_status ? ucfirst(str_replace('_', ' ', $ci->item_status)) : 'Complaint';
                $timeline[] = [
                    'type' => 'CHECKIN',
                    'label' => 'Check-In (' . $ci->voucher_number . ')',
                    'date' => Carbon::parse($ci->checkin_date)->format('d M Y'),
                    'sort_ts' => Carbon::parse($ci->item_created_at ?? $ci->checkin_date)->timestamp,
                    'badge' => 'bg-primary text-white',
                    'detail' => "Status: {$ciStatus}" . ($ci->created_by_name ? " • By {$ci->created_by_name}" : '') . ($ci->voucher_remarks ? " • {$ci->voucher_remarks}" : ''),
                ];
            }

            foreach ($boxServices as $srv) {
                $rem = (string) ($srv->remarks ?? '');
                $actionLbl = 'Service Completed';
                $badgeCls = 'bg-success text-white';
                if (str_contains($rem, '[SENT TO PUD')) {
                    $actionLbl = 'Sent to Pudukkad (PUD)';
                    $badgeCls = 'bg-secondary text-white';
                } elseif (str_contains($rem, '[FLASH')) {
                    $actionLbl = 'Flash (Dead Box)';
                    $badgeCls = 'bg-danger text-white';
                } elseif (str_contains($rem, '[SOFTWARE ISSUE')) {
                    $actionLbl = 'Software Issue (Dead Box)';
                    $badgeCls = 'bg-danger text-white';
                }
                $techName = $srv->technician->name ?? ($srv->creator->name ?? 'Technician');
                $partsCount = $srv->items ? $srv->items->count() : 0;
                $timeline[] = [
                    'type' => 'SERVICE',
                    'label' => "{$actionLbl} ({$srv->service_code})",
                    'date' => Carbon::parse($srv->service_date)->format('d M Y'),
                    'sort_ts' => Carbon::parse($srv->created_at ?? $srv->service_date)->timestamp,
                    'badge' => $badgeCls,
                    'detail' => "Tech: {$techName}" . ($partsCount > 0 ? " • {$partsCount} spare part(s)" : '') . ($rem ? " • {$rem}" : ''),
                ];
            }

            foreach ($boxQcs as $qc) {
                $qcLbl = match ($qc->qc_status) {
                    'tested_ok' => 'QC Passed (Tested OK)',
                    'flash' => 'QC Marked Dead (Flash)',
                    'complaint' => 'QC Rejected (Complaint)',
                    default => 'QC: ' . ucfirst(str_replace('_', ' ', (string) $qc->qc_status)),
                };
                $qcBadge = $qc->qc_status === 'tested_ok' ? 'bg-success text-white' : ($qc->qc_status === 'flash' ? 'bg-danger text-white' : 'bg-warning text-dark');
                $inspName = $qc->inspector->name ?? 'QC Inspector';
                $timeline[] = [
                    'type' => 'QC',
                    'label' => "{$qcLbl} ({$qc->voucher_number})",
                    'date' => Carbon::parse($qc->qc_date)->format('d M Y'),
                    'sort_ts' => Carbon::parse($qc->created_at ?? $qc->qc_date)->timestamp,
                    'badge' => $qcBadge,
                    'detail' => "Inspector: {$inspName}" . ($qc->remarks ? " • {$qc->remarks}" : ''),
                ];
            }

            foreach ($opCheckouts as $co) {
                $coStatus = $co->item_status ? ucfirst(str_replace('_', ' ', $co->item_status)) : 'Delivered';
                $timeline[] = [
                    'type' => 'CHECKOUT',
                    'label' => 'Check-Out (' . $co->voucher_number . ')',
                    'date' => Carbon::parse($co->checkout_date)->format('d M Y'),
                    'sort_ts' => Carbon::parse($co->item_created_at ?? $co->checkout_date)->timestamp,
                    'badge' => 'bg-info text-dark',
                    'detail' => "Dispatched as {$coStatus}" . ($co->created_by_name ? " • By {$co->created_by_name}" : '') . ($co->voucher_remarks ? " • {$co->voucher_remarks}" : ''),
                ];
            }

            usort($timeline, fn ($a, $b) => $b['sort_ts'] <=> $a['sort_ts']);

            $statusMeta = $this->resolveStatusMeta($effectiveStatus);

            $enrichedBoxes->push((object) [
                'box' => $box,
                'id' => $box->id,
                'barcode_number' => $box->barcode_number,
                'is_temporary' => $box->isTemporaryBarcode(),
                'box_model_id' => $box->box_model_id,
                'model_name' => $modelName,
                'model_code' => $box->boxModel->model_code ?? null,
                'raw_status' => $box->stb_status,
                'effective_status' => $effectiveStatus,
                'status_label' => $statusMeta['label'],
                'status_badge_class' => $statusMeta['badge_class'],
                'is_delivered' => $isCurrentlyDelivered,
                'is_dead' => $isDeadBox,
                'dead_category' => $deadCategory,
                'dead_box_date' => $deadBoxDate,
                'holder_label' => $isCurrentlyDelivered ? ('Operator (' . $operator->operator_name . ')') : 'Service Centre / Office',
                'ever_sent_to_pud' => $everSentToPud,
                'has_completed_service' => $hasCompletedService,
                'latest_checkin' => $latestCheckin,
                'checkin_count' => $opCheckins->count(),
                'latest_checkout' => $latestCheckout,
                'checkout_count' => $opCheckouts->count(),
                'latest_service' => $latestService,
                'latest_service_action' => $latestServiceAction,
                'service_count' => $serviceCount,
                'latest_qc' => $latestQc,
                'qc_count' => $qcCount,
                'latest_activity_at' => $latestActivityAt,
                'event_dates' => $eventDates,
                'timeline' => $timeline,
            ]);
        }

        // 4. Build dynamic Status-Wise Breakdown from real statuses (no hardcoded duplicate categories)
        $statusBreakdown = [];
        // Keep canonical display order for known statuses, then append any additional DB status dynamically
        $preferredOrder = ['complaint', 'reservice', 'service_done', 'tested_ok', 'delivered', 'flash', 'software_issue', 'send_to_pud', 'send_to_pk'];
        $orderedKeys = array_values(array_unique(array_merge($preferredOrder, array_keys($statusCounts))));

        foreach ($orderedKeys as $key) {
            $count = $statusCounts[$key] ?? 0;
            // Always show core operational statuses (or any custom DB status with > 0 boxes)
            if ($count > 0 || in_array($key, ['complaint', 'reservice', 'service_done', 'tested_ok', 'delivered', 'flash', 'software_issue', 'send_to_pud'], true)) {
                $meta = $this->resolveStatusMeta($key);
                $statusBreakdown[] = [
                    'key' => $key,
                    'label' => $meta['label'],
                    'short_label' => $meta['short_label'],
                    'icon' => $meta['icon'],
                    'badge_class' => $meta['badge_class'],
                    'bar_class' => $meta['bar_class'],
                    'count' => $count,
                    'percent' => $stats['total_boxes'] > 0 ? round(($count / $stats['total_boxes']) * 100, 1) : 0,
                ];
            }
        }

        arsort($modelCounts);

        // 5. Apply Box History Table Filters, Search, Date Range & Sorting
        $filtered = $enrichedBoxes;

        if ($request->filled('search')) {
            $search = strtolower(trim($request->search));
            $filtered = $filtered->filter(function ($row) use ($search) {
                $haystack = strtolower(implode(' ', array_filter([
                    $row->barcode_number,
                    $row->model_name,
                    $row->model_code,
                    $row->latest_checkin->voucher_number ?? '',
                    $row->latest_checkout->voucher_number ?? '',
                    $row->latest_service->service_code ?? '',
                    $row->latest_service->technician->name ?? '',
                    $row->box->remarks ?? '',
                ])));
                return str_contains($haystack, $search);
            });
        }

        if ($request->filled('box_model_id')) {
            $modelId = (int) $request->box_model_id;
            $filtered = $filtered->filter(fn ($row) => (int) $row->box_model_id === $modelId);
        }

        if ($request->filled('status')) {
            $statusFilter = $request->status;
            $filtered = $filtered->filter(function ($row) use ($statusFilter) {
                return match ($statusFilter) {
                    'in_house' => !$row->is_delivered,
                    'dead_box' => $row->is_dead,
                    'dead_box_office' => $row->is_dead && $row->dead_category === 'office',
                    'dead_box_operator' => $row->is_dead && $row->dead_category === 'operator',
                    'sent_to_pud_all' => $row->ever_sent_to_pud,
                    'service_completed' => $row->has_completed_service,
                    'serviced' => $row->service_count > 0,
                    default => $row->effective_status === $statusFilter || $row->raw_status === $statusFilter,
                };
            });
        }

        if ($request->filled('date_from') || $request->filled('date_to')) {
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');
            $filtered = $filtered->filter(function ($row) use ($dateFrom, $dateTo) {
                foreach ($row->event_dates as $d) {
                    $afterStart = !$dateFrom || $d >= $dateFrom;
                    $beforeEnd = !$dateTo || $d <= $dateTo;
                    if ($afterStart && $beforeEnd) {
                        return true;
                    }
                }
                return false;
            });
        }

        $sort = $request->get('sort', 'latest_activity');
        $filtered = match ($sort) {
            'checkin_desc' => $filtered->sortByDesc(fn ($r) => $r->latest_checkin ? ($r->latest_checkin->checkin_date . ' ' . str_pad((string) $r->latest_checkin->item_id, 10, '0', STR_PAD_LEFT)) : ''),
            'checkout_desc' => $filtered->sortByDesc(fn ($r) => $r->latest_checkout ? ($r->latest_checkout->checkout_date . ' ' . str_pad((string) $r->latest_checkout->item_id, 10, '0', STR_PAD_LEFT)) : ''),
            'barcode_asc' => $filtered->sortBy(fn ($r) => strtolower($r->barcode_number)),
            default => $filtered->sortByDesc(fn ($r) => $r->latest_activity_at->timestamp),
        };

        $filtered = $filtered->values();

        // Paginate filtered box history (15 per page)
        $perPage = 15;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $pagedItems = $filtered->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $boxHistory = new LengthAwarePaginator(
            $pagedItems,
            $filtered->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Box models dropdown (prioritizing models used by this operator, plus active models)
        $boxModels = BoxModel::where('status', 'active')->orderBy('model_name')->get();

        // 6. Voucher-Wise Check-In Details for this operator
        $checkinVoucherQuery = CheckinVoucher::with(['creator', 'items.setTopBox.boxModel'])
            ->where('operator_id', $operator->id);

        if ($request->filled('ci_search')) {
            $ciSearch = trim($request->ci_search);
            $checkinVoucherQuery->where(function ($q) use ($ciSearch) {
                $q->where('voucher_number', 'like', "%{$ciSearch}%")
                  ->orWhere('remarks', 'like', "%{$ciSearch}%")
                  ->orWhereHas('items', function ($iq) use ($ciSearch) {
                      $iq->where('barcode_number', 'like', "%{$ciSearch}%");
                  });
            });
        }
        if ($request->filled('ci_date_from')) {
            $checkinVoucherQuery->whereDate('checkin_date', '>=', $request->ci_date_from);
        }
        if ($request->filled('ci_date_to')) {
            $checkinVoucherQuery->whereDate('checkin_date', '<=', $request->ci_date_to);
        }

        $checkinVouchers = $checkinVoucherQuery
            ->orderBy('checkin_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15, ['*'], 'ci_page')
            ->withQueryString();

        // 7. Voucher-Wise Check-Out Details for this operator
        $checkoutVoucherQuery = CheckoutVoucher::with(['creator', 'items.setTopBox.boxModel'])
            ->where('operator_id', $operator->id);

        if ($request->filled('co_search')) {
            $coSearch = trim($request->co_search);
            $checkoutVoucherQuery->where(function ($q) use ($coSearch) {
                $q->where('voucher_number', 'like', "%{$coSearch}%")
                  ->orWhere('remarks', 'like', "%{$coSearch}%")
                  ->orWhereHas('items', function ($iq) use ($coSearch) {
                      $iq->where('barcode_number', 'like', "%{$coSearch}%");
                  });
            });
        }
        if ($request->filled('co_date_from')) {
            $checkoutVoucherQuery->whereDate('checkout_date', '>=', $request->co_date_from);
        }
        if ($request->filled('co_date_to')) {
            $checkoutVoucherQuery->whereDate('checkout_date', '<=', $request->co_date_to);
        }

        $checkoutVouchers = $checkoutVoucherQuery
            ->orderBy('checkout_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15, ['*'], 'co_page')
            ->withQueryString();

        // Automatically open relevant tab based on query params
        $defaultTab = 'overview';
        if ($request->anyFilled(['ci_search', 'ci_date_from', 'ci_date_to']) || $request->has('ci_page')) {
            $defaultTab = 'checkin_vouchers';
        } elseif ($request->anyFilled(['co_search', 'co_date_from', 'co_date_to']) || $request->has('co_page')) {
            $defaultTab = 'checkout_vouchers';
        } elseif ($request->anyFilled(['search', 'box_model_id', 'status', 'date_from', 'date_to', 'sort']) || $request->has('page')) {
            $defaultTab = 'history';
        }

        $activeTab = $request->get('tab', $defaultTab);
        if (!in_array($activeTab, ['overview', 'history', 'checkin_vouchers', 'checkout_vouchers'], true)) {
            $activeTab = 'overview';
        }

        return view('master.operators.show', compact(
            'operator',
            'stats',
            'statusBreakdown',
            'modelCounts',
            'boxHistory',
            'boxModels',
            'checkinVouchers',
            'checkoutVouchers',
            'activeTab',
            'sort'
        ));
    }

    /**
     * Resolve display metadata for any existing STB box status value.
     */
    private function resolveStatusMeta(string $status): array
    {
        return match ($status) {
            'complaint' => [
                'label' => 'Complaint (Pending Service)',
                'short_label' => 'Pending Service',
                'icon' => 'bi-exclamation-circle-fill',
                'badge_class' => 'bg-warning-subtle text-warning border border-warning',
                'bar_class' => 'bg-warning',
            ],
            'reservice' => [
                'label' => 'Reservice (< 30 Days)',
                'short_label' => 'Reservice',
                'icon' => 'bi-arrow-repeat',
                'badge_class' => 'bg-danger text-white border border-danger fw-bold',
                'bar_class' => 'bg-danger',
            ],
            'service_done' => [
                'label' => 'Service Done (QC Pending)',
                'short_label' => 'Service Done',
                'icon' => 'bi-tools',
                'badge_class' => 'bg-primary-subtle text-primary border border-primary',
                'bar_class' => 'bg-primary',
            ],
            'tested_ok' => [
                'label' => 'Tested OK (QC Passed)',
                'short_label' => 'Tested OK',
                'icon' => 'bi-patch-check-fill',
                'badge_class' => 'bg-success-subtle text-success border border-success',
                'bar_class' => 'bg-success',
            ],
            'delivered' => [
                'label' => 'Checked Out / Delivered',
                'short_label' => 'Checked Out',
                'icon' => 'bi-box-arrow-up-right',
                'badge_class' => 'bg-info-subtle text-info border border-info fw-bold',
                'bar_class' => 'bg-info',
            ],
            'flash' => [
                'label' => 'Flash (Dead Box)',
                'short_label' => 'Flash (Dead)',
                'icon' => 'bi-lightning-charge-fill',
                'badge_class' => 'bg-danger-subtle text-danger border border-danger',
                'bar_class' => 'bg-danger',
            ],
            'software_issue' => [
                'label' => 'Software Issue (Dead Box)',
                'short_label' => 'Software Dead',
                'icon' => 'bi-laptop',
                'badge_class' => 'bg-danger-subtle text-danger border border-danger fw-bold',
                'bar_class' => 'bg-danger',
            ],
            'send_to_pud' => [
                'label' => 'Sent to Pudukkad (PUD)',
                'short_label' => 'Sent to Pudukkad',
                'icon' => 'bi-truck',
                'badge_class' => 'bg-secondary-subtle text-dark border border-secondary fw-bold',
                'bar_class' => 'bg-secondary',
            ],
            'send_to_pk' => [
                'label' => 'Send to PK',
                'short_label' => 'Send to PK',
                'icon' => 'bi-send-fill',
                'badge_class' => 'bg-dark-subtle text-dark border border-secondary',
                'bar_class' => 'bg-dark',
            ],
            default => [
                'label' => ucfirst(str_replace('_', ' ', $status)),
                'short_label' => ucfirst(str_replace('_', ' ', $status)),
                'icon' => 'bi-tag-fill',
                'badge_class' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
                'bar_class' => 'bg-secondary',
            ],
        };
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'operator_name' => 'required|string|max:255',
            'operator_code' => 'required|string|max:50|unique:operators,operator_code',
            'contact_person' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
        ]);

        $operator = Operator::create($validated);

        ActivityLogService::log('CREATE_OPERATOR', "Created Cable Operator '{$operator->operator_name}' ({$operator->operator_code})");

        return redirect()->route('operators.index')->with('success', "Cable Operator '{$operator->operator_name}' created successfully!");
    }

    public function update(Request $request, $id)
    {
        $operator = Operator::findOrFail($id);

        $validated = $request->validate([
            'operator_name' => 'required|string|max:255',
            'operator_code' => 'required|string|max:50|unique:operators,operator_code,' . $id,
            'contact_person' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
        ]);

        $operator->update($validated);

        ActivityLogService::log('UPDATE_OPERATOR', "Updated Cable Operator '{$operator->operator_name}' ({$operator->operator_code})");

        return redirect()->route('operators.index')->with('success', "Cable Operator '{$operator->operator_name}' updated successfully!");
    }

    public function destroy($id)
    {
        $operator = Operator::findOrFail($id);
        
        if ($operator->boxes()->count() > 0) {
            return back()->with('error', "Cannot delete Operator '{$operator->operator_name}' because it has assigned Set Top Boxes.");
        }

        $name = $operator->operator_name;
        $operator->delete();

        ActivityLogService::log('DELETE_OPERATOR', "Deleted Cable Operator '{$name}'");

        return redirect()->route('operators.index')->with('success', "Cable Operator '{$name}' deleted successfully!");
    }

    /**
     * Import Cable Operators from CSV file (Super Admin Only)
     */
    public function importCsv(Request $request)
    {
        if (!Auth::user()->isAdmin()) {
            abort(403, 'Unauthorized access. Only Super Admin can import cable operators.');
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

        $header = fgetcsv($handle); // Read header line

        $importedCount = 0;
        $skippedCount = 0;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle, 1000, ',')) !== false) {
                if (count($row) < 2) {
                    $skippedCount++;
                    continue;
                }

                $operatorName = trim($row[0] ?? '');
                $operatorCode = trim($row[1] ?? '');
                $contactPerson = trim($row[2] ?? '');
                $mobile = trim($row[3] ?? '');
                $location = trim($row[4] ?? '');
                $status = strtolower(trim($row[5] ?? 'active'));
                if (!in_array($status, ['active', 'inactive'])) $status = 'active';

                if (empty($operatorName) || empty($operatorCode)) {
                    $skippedCount++;
                    continue;
                }

                $existing = Operator::where('operator_code', $operatorCode)->first();
                if ($existing) {
                    $existing->update([
                        'operator_name' => $operatorName,
                        'contact_person' => $contactPerson,
                        'mobile' => $mobile,
                        'location' => $location,
                        'status' => $status,
                    ]);
                    $importedCount++;
                } else {
                    Operator::create([
                        'operator_name' => $operatorName,
                        'operator_code' => $operatorCode,
                        'contact_person' => $contactPerson,
                        'mobile' => $mobile,
                        'location' => $location,
                        'status' => $status,
                    ]);
                    $importedCount++;
                }
            }

            fclose($handle);
            DB::commit();

            ActivityLogService::log('IMPORT_OPERATORS', "Super Admin imported {$importedCount} cable operators from CSV file.");

            return redirect()->route('operators.index')
                ->with('success', "Successfully imported/updated {$importedCount} Cable Operators from CSV file! ({$skippedCount} invalid rows skipped).");
        } catch (Exception $e) {
            DB::rollBack();
            if ($handle) fclose($handle);
            return back()->with('error', 'CSV Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Download Sample CSV for Cable Operator Import
     */
    public function downloadSampleCsv()
    {
        $filename = "operator_import_sample.csv";
        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=$filename",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['operator_name', 'operator_code', 'contact_person', 'mobile', 'location', 'status']);
            fputcsv($file, ['Kaloor Cable Vision', 'LCO-KLR-001', 'Suresh Kumar', '9847012345', 'Kaloor Junction, Ernakulam', 'active']);
            fputcsv($file, ['Ernakulam Digital Network', 'LCO-EKM-002', 'Mathew Joseph', '9847023456', 'MG Road, Kochi', 'active']);
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
