<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\JobCardCuttingSizeRatio;
use App\Models\JobCardImage;
use App\Models\JobCardOperation;
use App\Models\PurchaseOrder;
use App\Models\JobCardFabricDetail;
use App\Models\Brand;
use App\Models\Season;
use App\Models\ProcessGroup;
use App\Models\SizeRatio;
use App\Models\User;
use App\Models\JobCardIssueItem;
use App\Models\Item;

class JobCardEntry extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'job_card_no', 'reference_no', 'purchase_order_id', 'stock_entry_ids', 'service_provider_id', 'issue_store_id', 'receipt_store_id', 'brand_id', 'season_id', 'process_group_id', 'style_id', 'job_card_date', 'delivery_date', 'no_of_days','washing', 'width', 'mrp',
        'fs_qty', 'hs_qty', 'receipt_store', 'fit_id', 'patti_type_id', 'collar_type_id',
        'cuff_type_id', 'pocket_type_id', 'bottom_cut_id', 'cutting_master_id',
        'cutting_date', 'cutting_issue_unit', 'price_fs', 'price_hs',
        'total_qty_fs', 'total_qty_hs', 'grand_total_qty', 'additional_qty', 'average', 'remarks', 'status',
        'created_by', 'updated_by', 'size_ratio_id', 'ex_1_label', 'ex_2_label', 'fabric_type_id', 'sleeve_instances', 'job_card_type', 'attachment'
    ];

    protected $casts = [
        'stock_entry_ids' => 'array',
        'sleeve_instances' => 'array',
    ];

    public function cuttingMaster()
    {
        return $this->belongsTo(User::class , 'cutting_master_id');
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function serviceProvider()
    {
        return $this->belongsTo(ServiceProvider::class , 'service_provider_id');
    }

    public function issueStore()
    {
        return $this->belongsTo(StoreType::class , 'issue_store_id');
    }

    public function receiptStoreMapping()
    {
        return $this->belongsTo(StoreType::class , 'receipt_store_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function season()
    {
        return $this->belongsTo(Season::class);
    }

    public function processGroup()
    {
        return $this->belongsTo(ProcessGroup::class);
    }

    public function style()
    {
        return $this->belongsTo(Style::class);
    }

    public function sizeRatio()
    {
        return $this->belongsTo(SizeRatio::class);
    }

    public function cuttingSizeRatios()
    {
        return $this->hasMany(JobCardCuttingSizeRatio::class);
    }

    public function images()
    {
        return $this->hasMany(JobCardImage::class);
    }

    public function operations()
    {
        return $this->hasMany(JobCardOperation::class);
    }

    public function fabricDetails()
    {
        return $this->hasMany(JobCardFabricDetail::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class , 'created_by');
    }

    public function issueItems()
    {
        return $this->hasMany(JobCardIssueItem::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function sleeveMeters()
    {
        return $this->hasMany(JobCardSleeveMeter::class , 'job_card_id');
    }

    public function fabricSize()
    {
        return $this->belongsTo(FabricSize::class, 'width');
    }

    public function fit()
    {
        return $this->belongsTo(Fit::class , 'fit_id');
    }

    public function pattiType()
    {
        return $this->belongsTo(PattiType::class , 'patti_type_id');
    }

    public function collarType()
    {
        return $this->belongsTo(CollarType::class , 'collar_type_id');
    }

    public function cuffType()
    {
        return $this->belongsTo(CuffType::class , 'cuff_type_id');
    }

    public function pocketType()
    {
        return $this->belongsTo(PocketType::class , 'pocket_type_id');
    }

    public function bottomCut()
    {
        return $this->belongsTo(BottomCut::class , 'bottom_cut_id');
    }

    public function tasks()
    {
        return $this->hasMany(Task::class , 'job_card_entry_id');
    }

    public function fabricType()
    {
        return $this->belongsTo(FabricType::class, 'fabric_type_id');
    }
    public function receiptStore()
    {
        return $this->belongsTo(StoreType::class, 'receipt_store_id');
    }

    public function isFullyConvertedToFg()
    {
        $grandTotal = floatval($this->grand_total_qty ?? 0);
        if ($grandTotal <= 0) {
            return false;
        }

        $totalFgReceived = (float) \DB::table('production_receipt_items as pri')->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')->where('pr.job_card_id', $this->id)->where('pr.status', 'Posted')->sum('pri.qty_to_receive');

        if ($totalFgReceived < ($grandTotal - 0.001)) {
            return false;
        }

        $baseOrdered = max(0, $grandTotal - floatval($this->additional_qty ?? 0));
        if ($baseOrdered <= 0) {
            $baseFabrics = $this->fabricDetails ? $this->fabricDetails->where('is_additional', 0) : collect();
            if ($baseFabrics->isNotEmpty() && $baseFabrics->first()->quantities) {
                $baseOrdered = $baseFabrics->first()->quantities->sum('total_qty');
            }
        }
        if ($baseOrdered <= 0) {
            $baseOrdered = ($this->total_qty_fs ?? 0) + ($this->total_qty_hs ?? 0);
        }
        if ($baseOrdered <= 0) {
            $baseOrdered = $grandTotal;
        }

        $baseReceived = (float) \DB::table('production_receipt_items as pri')
            ->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')
            ->where('pr.job_card_id', $this->id)
            ->where('pr.status', 'Posted')
            ->where(function ($q) {
                $q->where('pr.is_additional', 0)
                  ->orWhereNull('pr.is_additional')
                  ->orWhereNull('pr.job_card_fabric_detail_id');
            })
            ->sum('pri.qty_to_receive');

        if ($baseOrdered > 0 && $baseReceived < ($baseOrdered - 0.001)) {
            return false;
        }

        $additionalBatches = $this->fabricDetails ? $this->fabricDetails->where('is_additional', 1)->groupBy(function ($item) {
            return $item->additional_batch_no ?? ($item->created_at ? $item->created_at->format('Y-m-d H:i') : $item->id);
        }) : collect();

        foreach ($additionalBatches as $batchGroup) {
            $firstFab = $batchGroup->first();
            $bOrdered = ($firstFab && $firstFab->quantities) ? $firstFab->quantities->sum('total_qty') : 0;
            if ($bOrdered <= 0) {
                $bOrdered = $batchGroup->sum('total_qty');
            }
            $bIds = $batchGroup->pluck('id')->toArray();
            $bReceived = (float) \DB::table('production_receipt_items as pri')->join('production_receipts as pr', 'pri.production_receipt_id', '=', 'pr.id')->where('pr.job_card_id', $this->id)->where('pr.status', 'Posted')->where('pr.is_additional', 1)->whereIn('pr.job_card_fabric_detail_id', $bIds)->sum('pri.qty_to_receive');
            if ($bOrdered > 0 && $bReceived < ($bOrdered - 0.001)) {
                return false;
            }
        }

        return true;
    }

    public function pendingReasons()
    {
        return $this->hasMany(\App\Models\JobCardPendingReason::class, 'job_card_id');
    }
}
