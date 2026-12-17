import 'dart:typed_data';

import 'package:intl/intl.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

import '../../core/business_timezone.dart';
import 'data/staff_model.dart';
import 'data/staff_report_model.dart';

final _dateFormat = DateFormat('EEE, d MMM yyyy');
final _timeFormat = DateFormat('h:mm a');

const _statusLabels = {
  'not_applicable': 'N/A',
  'absent': 'Absent',
  'incomplete': 'Incomplete',
  'overtime': 'Overtime',
  'present': 'Present',
};

/// Builds a PDF mirroring `staff_monthly_report_screen.dart`'s on-screen
/// summary + daily time log, using the same `formatReportHours`/
/// `formatReportPay` helpers so the two never disagree.
Future<Uint8List> buildMonthlyReportPdf(
  Staff staff,
  StaffMonthlyReport report,
) async {
  final doc = pw.Document();
  final periodLabel = report.period == 'month'
      ? DateFormat('MMMM yyyy').format(report.periodStart)
      : '${DateFormat('d MMM').format(report.periodStart)} – '
            '${DateFormat('d MMM yyyy').format(report.periodEnd)}';
  final joiningDate = DateTime.parse(staff.joiningDate);

  doc.addPage(
    pw.MultiPage(
      pageFormat: PdfPageFormat.a4,
      build: (context) => [
        pw.Header(
          level: 0,
          child: pw.Column(
            crossAxisAlignment: pw.CrossAxisAlignment.start,
            children: [
              pw.Text(
                'Attendance & Pay Report',
                style: pw.TextStyle(
                  fontSize: 18,
                  fontWeight: pw.FontWeight.bold,
                ),
              ),
              pw.SizedBox(height: 4),
              pw.Text('${staff.fullName} (${staff.staffCode}) — $periodLabel'),
            ],
          ),
        ),
        pw.SizedBox(height: 16),
        _buildSummaryTable(report),
        pw.SizedBox(height: 20),
        pw.Text(
          'Daily Time Log',
          style: pw.TextStyle(fontSize: 14, fontWeight: pw.FontWeight.bold),
        ),
        pw.SizedBox(height: 8),
        _buildDailyLogTable(report, joiningDate),
      ],
    ),
  );

  return doc.save();
}

pw.Widget _buildSummaryTable(StaffMonthlyReport report) {
  pw.Widget cell(String text, {bool bold = false}) => pw.Padding(
    padding: const pw.EdgeInsets.symmetric(vertical: 4, horizontal: 6),
    child: pw.Text(
      text,
      style: pw.TextStyle(fontWeight: bold ? pw.FontWeight.bold : null),
    ),
  );

  return pw.Table(
    border: pw.TableBorder.all(color: PdfColors.grey400),
    children: [
      pw.TableRow(
        children: [
          cell('Working Days', bold: true),
          cell('${report.workingDays}'),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Total Hours', bold: true),
          cell(formatReportHours(report.totalHours)),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Avg Hours/Day', bold: true),
          cell(formatReportHours(report.avgHours)),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Overtime Hours', bold: true),
          cell(formatReportHours(report.overtimeHours)),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Base Pay', bold: true),
          cell(formatReportPay(report.basePay, report.currency)),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Overtime Pay', bold: true),
          cell(formatReportPay(report.overtimePay, report.currency)),
        ],
      ),
      pw.TableRow(
        children: [
          cell('Total Pay', bold: true),
          cell(formatReportPay(report.totalPay, report.currency), bold: true),
        ],
      ),
    ],
  );
}

pw.Widget _buildDailyLogTable(StaffMonthlyReport report, DateTime joiningDate) {
  return pw.TableHelper.fromTextArray(
    headers: ['Date', 'Check-in', 'Check-out', 'Hours', 'Break', 'Status'],
    data: [
      for (final log in report.dailyLogs)
        [
          _dateFormat.format(DateTime.parse(log.date)),
          log.checkIns.isEmpty
              ? '—'
              : log.checkIns
                    .map(
                      (checkIn) =>
                          _timeFormat.format(BusinessTimezone.from(checkIn)),
                    )
                    .join('\n'),
          log.checkOuts.isEmpty
              ? '—'
              : log.checkOuts
                    .map(
                      (checkOut) => checkOut == null
                          ? '—'
                          : _timeFormat.format(BusinessTimezone.from(checkOut)),
                    )
                    .join('\n'),
          log.hoursWorked == null ? '—' : formatReportHours(log.hoursWorked!),
          log.breakMinutes > 0 ? formatReportHours(log.breakMinutes / 60) : '—',
          _statusLabels[log.statusFor(joiningDate)] ?? 'Present',
        ],
    ],
    headerStyle: pw.TextStyle(fontWeight: pw.FontWeight.bold),
    cellAlignment: pw.Alignment.centerLeft,
    border: pw.TableBorder.all(color: PdfColors.grey400),
    headerDecoration: const pw.BoxDecoration(color: PdfColors.grey200),
  );
}
