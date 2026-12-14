/// Formats decimal hours as e.g. "8h 3m", shared by the on-screen monthly
/// report and its PDF export so the two never disagree.
String formatReportHours(double hours) {
  final totalMinutes = (hours * 60).round();
  final h = totalMinutes ~/ 60;
  final m = totalMinutes % 60;
  if (h > 0 && m > 0) return '${h}h ${m}m';
  if (h > 0) return '${h}h';
  return '${m}m';
}

/// Formats a nullable pay amount as e.g. "$240.00 AUD", or "—" when the
/// amount couldn't be calculated (see StaffReportService on the backend).
String formatReportPay(double? amount, String? currency) {
  if (amount == null) return '—';
  return '\$${amount.toStringAsFixed(2)} ${currency ?? ''}'.trim();
}

class DailyAttendanceLog {
  const DailyAttendanceLog({
    required this.date,
    this.checkIn,
    this.checkOut,
    this.hoursWorked,
    required this.breakMinutes,
    required this.isWorkingDay,
    required this.overtimeHours,
  });

  factory DailyAttendanceLog.fromJson(Map<String, dynamic> json) {
    return DailyAttendanceLog(
      date: json['date'] as String,
      checkIn: json['check_in'] == null
          ? null
          : DateTime.parse(json['check_in'] as String),
      checkOut: json['check_out'] == null
          ? null
          : DateTime.parse(json['check_out'] as String),
      hoursWorked: (json['hours_worked'] as num?)?.toDouble(),
      breakMinutes: json['break_minutes'] as int,
      isWorkingDay: json['is_working_day'] as bool,
      overtimeHours: (json['overtime_hours'] as num).toDouble(),
    );
  }

  final String date;
  final DateTime? checkIn;
  final DateTime? checkOut;
  final double? hoursWorked;
  final int breakMinutes;
  final bool isWorkingDay;
  final double overtimeHours;

  /// 'not_applicable' / 'absent' / 'incomplete' / 'overtime' / 'present' —
  /// shared by the on-screen daily log and the PDF export so they never
  /// disagree.
  String statusFor(DateTime joiningDate) {
    final day = DateTime.parse(date);
    final joinedDateOnly = DateTime(
      joiningDate.year,
      joiningDate.month,
      joiningDate.day,
    );
    if (day.isBefore(joinedDateOnly)) return 'not_applicable';
    if (!isWorkingDay) return 'absent';
    if (checkOut == null) return 'incomplete';
    if (overtimeHours > 0) return 'overtime';
    return 'present';
  }
}

class StaffMonthlyReport {
  const StaffMonthlyReport({
    required this.month,
    required this.currency,
    required this.dailyLogs,
    required this.workingDays,
    required this.totalHours,
    required this.avgHours,
    required this.regularHours,
    required this.overtimeHours,
    required this.basePay,
    this.overtimePay,
    required this.totalPay,
  });

  factory StaffMonthlyReport.fromJson(Map<String, dynamic> json) {
    final summary = json['summary'] as Map<String, dynamic>;

    return StaffMonthlyReport(
      month: json['month'] as String,
      currency: json['currency'] as String?,
      dailyLogs: (json['daily_logs'] as List)
          .map(
            (log) => DailyAttendanceLog.fromJson(log as Map<String, dynamic>),
          )
          .toList(),
      workingDays: summary['working_days'] as int,
      totalHours: (summary['total_hours'] as num).toDouble(),
      avgHours: (summary['avg_hours'] as num).toDouble(),
      regularHours: (summary['regular_hours'] as num).toDouble(),
      overtimeHours: (summary['overtime_hours'] as num).toDouble(),
      basePay: (summary['base_pay'] as num).toDouble(),
      overtimePay: (summary['overtime_pay'] as num?)?.toDouble(),
      totalPay: (summary['total_pay'] as num).toDouble(),
    );
  }

  final String month;
  final String? currency;
  final List<DailyAttendanceLog> dailyLogs;
  final int workingDays;
  final double totalHours;
  final double avgHours;
  final double regularHours;
  final double overtimeHours;
  final double basePay;
  final double? overtimePay;
  final double totalPay;
}
