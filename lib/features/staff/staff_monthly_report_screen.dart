import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:printing/printing.dart';

import '../../core/business_timezone.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_radius.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/date_time_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import '../../shared_widgets/app_section_card.dart';
import '../../shared_widgets/app_segmented_control.dart';
import 'data/staff_api_service.dart';
import 'data/staff_model.dart';
import 'data/staff_report_model.dart';
import 'staff_report_pdf.dart';

class StaffMonthlyReportScreen extends StatefulWidget {
  const StaffMonthlyReportScreen({super.key, required this.staff});

  final Staff staff;

  @override
  State<StaffMonthlyReportScreen> createState() =>
      _StaffMonthlyReportScreenState();
}

const _periodOptions = ['Week', 'Fortnight', 'Month'];
const _periodKeys = {
  'Week': 'week',
  'Fortnight': 'fortnight',
  'Month': 'month',
};
const _periodLabels = {
  'week': 'Week',
  'fortnight': 'Fortnight',
  'month': 'Month',
};

class _StaffMonthlyReportScreenState extends State<StaffMonthlyReportScreen> {
  final _apiService = const StaffApiService();

  DateTime _referenceDate = BusinessTimezone.now();
  String _period = 'month';
  StaffMonthlyReport? _report;
  bool _isLoading = true;
  bool _isRefreshing = false;
  bool _isExporting = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final isFirstLoad = _isLoading;
    setState(() {
      if (!isFirstLoad) _isRefreshing = true;
      _error = null;
    });

    try {
      final report = await _apiService.getMonthlyReport(
        staffId: widget.staff.id,
        period: _period,
        referenceDate: _referenceDate,
      );
      if (!mounted) return;
      setState(() {
        _report = report;
        _isLoading = false;
        _isRefreshing = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _isRefreshing = false;
        _error = e.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _isRefreshing = false;
        _error = 'Could not load the report. Please try again.';
      });
    }
  }

  void _changePeriod(String periodLabel) {
    setState(() => _period = _periodKeys[periodLabel]!);
    _load();
  }

  void _shiftReferenceDate(int delta) {
    setState(() {
      _referenceDate = switch (_period) {
        'week' => _referenceDate.add(Duration(days: 7 * delta)),
        'fortnight' => _referenceDate.add(Duration(days: 14 * delta)),
        _ => DateTime(
          _referenceDate.year,
          _referenceDate.month + delta,
          _referenceDate.day,
        ),
      };
    });
    _load();
  }

  /// Full month name for a monthly view, or a "d MMM – d MMM yyyy" range for
  /// week/fortnight views — built from the period actually returned by the
  /// backend, not the (possibly mid-period) reference date.
  String _periodHeaderLabel(StaffMonthlyReport report) {
    if (report.period == 'month') {
      return DateTimeUtils.formatMonthYear(report.periodStart);
    }
    final start = DateFormat('d MMM').format(report.periodStart);
    final end = DateFormat('d MMM yyyy').format(report.periodEnd);
    return '$start – $end';
  }

  Future<void> _exportPdf() async {
    final report = _report;
    if (report == null || _isExporting) return;

    setState(() => _isExporting = true);
    try {
      final bytes = await buildMonthlyReportPdf(widget.staff, report);
      final rangeLabel = DateTimeUtils.toApiDate(report.periodStart);
      await Printing.sharePdf(
        bytes: bytes,
        filename: '${widget.staff.staffCode}_${report.period}_$rangeLabel.pdf',
      );
    } catch (_) {
      if (!mounted) return;
      SnackbarUtils.showError(
        context,
        'Could not generate the PDF. Please try again.',
      );
    } finally {
      if (mounted) setState(() => _isExporting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text('${widget.staff.fullName} · Attendance Report'),
        actions: [
          if (_report != null)
            IconButton(
              onPressed: _isExporting ? null : _exportPdf,
              tooltip: 'Export as PDF',
              icon: _isExporting
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.picture_as_pdf_outlined),
            ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: [
            AppSegmentedControl(
              options: _periodOptions,
              value: _periodLabels[_period]!,
              onChanged: _changePeriod,
            ),
            const SizedBox(height: AppSpacing.lg),
            _buildPeriodHeader(),
            const SizedBox(height: AppSpacing.lg),
            if (_isLoading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: AppSpacing.xl),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              Column(
                children: [
                  Text(
                    _error!,
                    textAlign: TextAlign.center,
                    style: AppTypography.bodyMd(color: AppColors.error),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  TextButton(onPressed: _load, child: const Text('Retry')),
                ],
              )
            else if (_report != null) ...[
              _buildSummaryCard(_report!),
              const SizedBox(height: AppSpacing.xl),
              _buildDailyLogCard(_report!),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildPeriodHeader() {
    final report = _report;
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        IconButton(
          onPressed: () => _shiftReferenceDate(-1),
          icon: const Icon(Icons.chevron_left),
        ),
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              report == null
                  ? _periodLabels[_period]!
                  : _periodHeaderLabel(report),
              style: AppTypography.titleMd(color: AppColors.textPrimary),
            ),
            if (_isRefreshing) ...[
              const SizedBox(width: AppSpacing.sm),
              const SizedBox(
                width: 14,
                height: 14,
                child: CircularProgressIndicator(strokeWidth: 2),
              ),
            ],
          ],
        ),
        IconButton(
          onPressed: () => _shiftReferenceDate(1),
          icon: const Icon(Icons.chevron_right),
        ),
      ],
    );
  }

  Widget _buildSummaryCard(StaffMonthlyReport report) {
    return AppSectionCard(
      letter: 'A',
      title: 'Summary',
      subtitle: 'Hours, overtime & pay for the period',
      children: [
        Wrap(
          spacing: AppSpacing.md,
          runSpacing: AppSpacing.md,
          children: [
            _StatCard(label: 'Working Days', value: '${report.workingDays}'),
            _StatCard(
              label: 'Total Hours',
              value: formatReportHours(report.totalHours),
            ),
            _StatCard(
              label: 'Avg Hours/Day',
              value: formatReportHours(report.avgHours),
            ),
            _StatCard(
              label: 'Overtime Hours',
              value: formatReportHours(report.overtimeHours),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        _PayCard(
          label: 'Total Pay',
          value: formatReportPay(report.totalPay, report.currency),
          breakdown:
              'Base ${formatReportPay(report.basePay, report.currency)}'
              ' + Overtime ${formatReportPay(report.overtimePay, report.currency)}',
        ),
      ],
    );
  }

  Widget _buildDailyLogCard(StaffMonthlyReport report) {
    return AppSectionCard(
      letter: 'B',
      title: 'Daily Time Log',
      subtitle: 'Check-in, check-out & break for each day',
      children: [
        if (report.dailyLogs.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: AppSpacing.lg),
            child: Text(
              'No days to show yet for this period.',
              style: AppTypography.bodyMd(color: AppColors.textMuted),
            ),
          )
        else
          for (var i = 0; i < report.dailyLogs.length; i++) ...[
            if (i > 0) const Divider(height: AppSpacing.xl),
            _DailyLogRow(
              log: report.dailyLogs[i],
              joiningDate: DateTime.parse(widget.staff.joiningDate),
            ),
          ],
      ],
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 150,
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surfaceInput,
        borderRadius: BorderRadius.circular(AppRadius.base),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: AppTypography.labelSm(color: AppColors.textMuted)),
          const SizedBox(height: AppSpacing.xs),
          Text(
            value,
            style: AppTypography.titleMd(color: AppColors.textPrimary),
          ),
        ],
      ),
    );
  }
}

class _PayCard extends StatelessWidget {
  const _PayCard({
    required this.label,
    required this.value,
    required this.breakdown,
  });

  final String label;
  final String value;
  final String breakdown;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surfaceHighlight,
        borderRadius: BorderRadius.circular(AppRadius.base),
        border: Border.all(color: AppColors.secondaryButtonBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: AppTypography.labelSm(color: AppColors.secondaryButtonText),
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            value,
            style: AppTypography.headlineSm(color: AppColors.primary),
          ),
          const SizedBox(height: AppSpacing.xs),
          Text(
            breakdown,
            style: AppTypography.bodyMd(color: AppColors.textMuted),
          ),
        ],
      ),
    );
  }
}

class _DailyLogRow extends StatelessWidget {
  const _DailyLogRow({required this.log, required this.joiningDate});

  final DailyAttendanceLog log;
  final DateTime joiningDate;

  String get _status => log.statusFor(joiningDate);

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              DateFormat('EEE, d MMM yyyy').format(DateTime.parse(log.date)),
              style: AppTypography.labelLg(color: AppColors.textPrimary),
            ),
            _DayStatusChip(status: _status),
          ],
        ),
        const SizedBox(height: AppSpacing.xs),
        if (log.checkIns.isEmpty)
          Text(
            'No check-in',
            style: AppTypography.bodyMd(color: AppColors.textSecondary),
          )
        else
          for (var i = 0; i < log.checkIns.length; i++)
            Text(
              '${DateTimeUtils.formatTime(BusinessTimezone.from(log.checkIns[i]))}'
              ' – ${log.checkOuts[i] == null ? '—' : DateTimeUtils.formatTime(BusinessTimezone.from(log.checkOuts[i]!))}',
              style: AppTypography.bodyMd(color: AppColors.textSecondary),
            ),
        const SizedBox(height: AppSpacing.xs),
        Text(
          'Hours: ${log.hoursWorked == null ? '—' : formatReportHours(log.hoursWorked!)}'
          '   ·   Break: ${log.breakMinutes > 0 ? formatReportHours(log.breakMinutes / 60) : '—'}',
          style: AppTypography.bodySm(color: AppColors.textMuted),
        ),
      ],
    );
  }
}

class _DayStatusChip extends StatelessWidget {
  const _DayStatusChip({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (label, background, textColor) = switch (status) {
      'absent' => (
        'Absent',
        AppColors.errorContainer,
        AppColors.onErrorContainer,
      ),
      'incomplete' => (
        'Incomplete',
        AppColors.breakBackground,
        AppColors.breakText,
      ),
      'overtime' => (
        'Overtime',
        AppColors.secondaryButtonBackground,
        AppColors.secondaryButtonText,
      ),
      'not_applicable' => ('N/A', AppColors.surfaceInput, AppColors.textMuted),
      _ => ('Present', AppColors.onDutyBackground, AppColors.onDutyText),
    };

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.xs,
      ),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.full),
      ),
      child: Text(label, style: AppTypography.labelSm(color: textColor)),
    );
  }
}
