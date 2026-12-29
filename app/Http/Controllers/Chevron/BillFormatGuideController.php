<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Bill\ViewBillFormatGuideRequest;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillSample;
use Illuminate\Contracts\View\View;

/**
 * The Bill Format Guide (context/plans/111): each print with sample data and where each value is typed.
 */
class BillFormatGuideController extends Controller
{
    public function index(ViewBillFormatGuideRequest $request): View
    {
        $requested = $request->query('format');
        $format = BillFormats::printedCode(is_string($requested) ? $requested : null);
        $data = BillSample::viewData($format);

        return view('chevron.cnf.bills.format-guide', [
            'format'  => $format,
            'formats' => BillFormats::options(),
            'rows'    => BillSample::rows($format, $data['bill'], view(BillFormats::viewFor($format), $data)->render()),
        ]);
    }

    /** The print itself with the sample bill. The guide shows it in a frame. */
    public function sample(ViewBillFormatGuideRequest $request, string $format): View
    {
        abort_unless($format === BillFormats::GENERAL || BillFormats::isAssignable($format), 404);

        return view(BillFormats::viewFor($format), BillSample::viewData($format));
    }
}
