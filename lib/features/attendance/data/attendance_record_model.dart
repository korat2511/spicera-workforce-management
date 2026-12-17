class AttendanceRecord {
  const AttendanceRecord({
    required this.id,
    required this.type,
    required this.recordedAt,
    this.status,
    this.photoUrl,
    required this.staffId,
    required this.staffFullName,
    required this.staffCode,
    this.shiftName,
    this.locationName,
  });

  factory AttendanceRecord.fromJson(Map<String, dynamic> json) {
    final staff = json['staff'] as Map<String, dynamic>;
    final shift = json['shift'] as Map<String, dynamic>?;
    final location = json['location'] as Map<String, dynamic>?;

    return AttendanceRecord(
      id: json['id'] as int,
      type: json['type'] as String,
      recordedAt: DateTime.parse(json['recorded_at'] as String),
      status: json['status'] as String?,
      photoUrl: json['photo_url'] as String?,
      staffId: staff['id'] as int,
      staffFullName: staff['full_name'] as String,
      staffCode: staff['staff_code'] as String,
      shiftName: shift?['name'] as String?,
      locationName: location?['name'] as String?,
    );
  }

  final int id;

  /// 'check_in', 'check_out', 'break_start' or 'break_end'.
  final String type;

  /// UTC instant — use `BusinessTimezone.from(recordedAt)` (not
  /// `.toLocal()`, which converts to the device's timezone rather than the
  /// business's) before formatting for display or comparing to "today".
  final DateTime recordedAt;

  /// 'on_time' / 'late' / 'early_leave' / 'overtime', or null when the
  /// staff member has no assigned shift to compare against.
  final String? status;

  final String? photoUrl;
  final int staffId;
  final String staffFullName;
  final String staffCode;
  final String? shiftName;

  /// Where the kiosk that recorded this punch is assigned, or null if the
  /// kiosk has no location (or this is a synthetic/admin-entered record).
  final String? locationName;

  bool get isCheckIn => type == 'check_in';
  bool get isCheckOut => type == 'check_out';
  bool get isBreakStart => type == 'break_start';
  bool get isBreakEnd => type == 'break_end';
}
