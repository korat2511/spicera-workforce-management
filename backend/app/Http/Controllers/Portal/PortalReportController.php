<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\AuthorizesPortalStaffAccess;
use App\Models\Business;
use App\Models\Staff;
use App\Services\StaffReportService;
use App\Support\PortalContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PortalReportController extends Controller
{
    use AuthorizesPortalStaffAccess;

    public function __construct(private readonly StaffReportService $staffReportService) {}

    public function index(): View
    {
        $business = PortalContext::resolve();
        $locationIds = PortalContext::locationFilterIds();

        $staffOptions = Staff::query()
            ->where('business_id', $business->id)
            ->when(
                $locationIds !== null,
                fn ($query) => $query->whereHas('locations', fn ($q) => $q->whereIn('locations.id', $locationIds)),
            )
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'staff_code']);

        return view('portal.reports.index', ['staffOptions' => $staffOptions]);
    }

    public function show(Staff $staff, Request $request): View
    {
        [$business, $report, $period, $anchorDate] = $this->buildReport($staff, $request);

        return view('portal.reports.show', [
            'staff' => $staff,
            'report' => $report,
            'period' => $period,
            'date' => $anchorDate->toDateString(),
        ]);
    }

    /**
     * Exports the same report shown on the page as a PDF, mirroring the
     * Flutter app's `staff_report_pdf.dart` layout exactly (same summary
     * fields, same "Daily Time Log" table) so the portal and mobile app
     * never disagree on what a staff member's report looks like.
     */
    public function download(Staff $staff, Request $request): Response
    {
        [$business, $report, $period] = $this->buildReport($staff, $request);
        $timezone = $business->timezone ?? 'UTC';

        $periodStart = CarbonImmutable::parse($report['period_start']);
        $periodEnd = CarbonImmutable::parse($report['period_end']);
        $periodLabel = $period === 'month'
            ? $periodStart->format('F Y')
            : $periodStart->format('d M').' – '.$periodEnd->format('d M Y');

        $pdf = Pdf::loadView('portal.reports.pdf', [
            'staff' => $staff,
            'report' => $report,
            'periodLabel' => $periodLabel,
            'timezone' => $timezone,
            'joiningDate' => $staff->joining_date->toDateString(),
            'statusLabels' => [
                'not_applicable' => 'N/A',
                'absent' => 'Absent',
                'incomplete' => 'Incomplete',
                'overtime' => 'Overtime',
                'present' => 'Present',
            ],
        ]);

        $filename = "{$staff->staff_code}-{$report['period']}-{$report['period_start']}.pdf";

        return $pdf->download($filename);
    }

    /**
     * @return array{0: Business, 1: array<string, mixed>, 2: string, 3: CarbonImmutable}
     */
    private function buildReport(Staff $staff, Request $request): array
    {
        $business = $this->authorizeStaffAccess($staff, $request);

        $period = in_array($request->query('period'), ['week', 'fortnight', 'month'], true)
            ? $request->query('period')
            : 'month';

        $anchorDate = $request->query('date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->query('date'), $business->timezone ?? 'UTC')
            : CarbonImmutable::now($business->timezone ?? 'UTC');

        $report = $this->staffReportService->report($business, $staff, $period, $anchorDate);

        return [$business, $report, $period, $anchorDate];
    }
}
