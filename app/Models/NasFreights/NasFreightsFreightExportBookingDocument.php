<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsFreightExportBookingDocument extends Model
{
    public const EXPORT_BL = 'export_bl';

    public const HAWB_HBL = 'hawb_hbl';

    public const EXP = 'exp';

    public const SHIPPING_BILL = 'shipping_bill';

    /**
     * The booking columns that held the single value before these rows existed. They stay in the
     * table as the untouched original; nothing reads or writes them any more.
     *
     * @var array<int, string>
     */
    public const LEGACY_BOOKING_COLUMNS = [
        'export_bl_no', 'bl_date', 'hawb_hbl_no', 'hawb_hbl_date',
        'exp_no', 'exp_date', 'invoice_no', 'invoice_date',
    ];

    protected $table = 'nas_freights_freight_export_booking_documents';

    protected $fillable = ['export_booking_id', 'party_document_no', 'doc_type', 'doc_no', 'doc_date', 'sort_order'];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
        ];
    }

    public function exportBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightExportBooking::class, 'export_booking_id');
    }
}
