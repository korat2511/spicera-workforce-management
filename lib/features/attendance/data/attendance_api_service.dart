import 'dart:io';

import 'package:intl/intl.dart';

import '../../../core/network/api_client.dart';
import '../../../core/utils/date_time_utils.dart';
import 'attendance_record_model.dart';

class AttendanceApiService {
  const AttendanceApiService();

  Future<AttendanceRecord> punch({
    required String pin,
    required File photo,
  }) async {
    final response = await ApiClient.postMultipart(
      path: '/attendance/punch',
      fields: {'pin': pin},
      file: photo,
      fileFieldName: 'photo',
    );

    return AttendanceRecord.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<AttendanceRecord> breakStart({required String pin}) async {
    final response = await ApiClient.postJson(
      path: '/attendance/break/start',
      body: {'pin': pin},
    );

    return AttendanceRecord.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<AttendanceRecord> breakEnd({required String pin}) async {
    final response = await ApiClient.postJson(
      path: '/attendance/break/end',
      body: {'pin': pin},
    );

    return AttendanceRecord.fromJson(response['data'] as Map<String, dynamic>);
  }

  /// Returns every attendance record matching the filters — the backend
  /// caps each page at 100 records, so this follows `pagination.last_page`
  /// until exhausted instead of silently truncating busy days.
  Future<List<AttendanceRecord>> list({
    String? search,
    String? status,
    int? staffId,
    DateTime? dateFrom,
    DateTime? dateTo,
    int? locationId,
    int perPage = 100,
  }) async {
    final records = <AttendanceRecord>[];
    var page = 1;

    while (true) {
      final query = <String, String>{
        'page': '$page',
        'per_page': '$perPage',
        if (search != null && search.isNotEmpty) 'search': search,
        'status': ?status,
        if (staffId != null) 'staff_id': '$staffId',
        if (dateFrom != null) 'date_from': DateTimeUtils.toApiDate(dateFrom),
        if (dateTo != null) 'date_to': DateTimeUtils.toApiDate(dateTo),
        if (locationId != null) 'location_id': '$locationId',
      };

      final path = Uri(path: '/attendance', queryParameters: query).toString();
      final response = await ApiClient.get(path);
      final data = response['data'] as Map<String, dynamic>;
      final attendance = data['attendance'] as List;
      records.addAll(
        attendance.map(
          (e) => AttendanceRecord.fromJson(e as Map<String, dynamic>),
        ),
      );

      final lastPage =
          (data['pagination'] as Map<String, dynamic>?)?['last_page'] as int? ??
          1;
      if (page >= lastPage) break;
      page++;
    }

    return records;
  }

  /// Admin-entered check-out for a staff member whose session was left open
  /// — a past day with no check-out, or today's still-active session.
  Future<AttendanceRecord> setAdminCheckout({
    required int staffId,
    required DateTime recordedAt,
  }) async {
    final response = await ApiClient.postJson(
      path: '/staff/$staffId/attendance/checkout',
      body: {'recorded_at': DateFormat('yyyy-MM-dd HH:mm').format(recordedAt)},
    );

    return AttendanceRecord.fromJson(response['data'] as Map<String, dynamic>);
  }
}
