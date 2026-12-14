import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import '../../core/constants/app_radius.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/date_time_utils.dart';
import '../../core/utils/responsive_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import '../locations/data/location_api_service.dart';
import '../locations/data/location_model.dart';
import '../staff/data/staff_api_service.dart';
import '../staff/data/staff_model.dart';
import 'data/attendance_api_service.dart';
import 'data/attendance_record_model.dart';

const int _rosterStaffFlex = 40;
const int _rosterTimeFlex = 22;
const int _rosterHoursFlex = 18;
const int _rosterBreakFlex = 18;
const int _rosterStatusFlex = 22;
const int _rosterActionFlex = 15;
const double _rosterMidGap = AppSpacing.md;

const int _dateSwiperDays = 21;

bool _isSameDay(DateTime a, DateTime b) =>
    a.year == b.year && a.month == b.month && a.day == b.day;

DateTime _dateOnly(DateTime dateTime) =>
    DateTime(dateTime.year, dateTime.month, dateTime.day);

String _formatDuration(Duration duration) {
  final hours = duration.inMinutes ~/ 60;
  final minutes = duration.inMinutes % 60;
  if (hours > 0 && minutes > 0) return '${hours}h ${minutes}m';
  if (hours > 0) return '${hours}h';
  return '${minutes}m';
}

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key});

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  final _apiService = const AttendanceApiService();
  final _staffApiService = const StaffApiService();
  final _locationApiService = const LocationApiService();
  final _searchController = TextEditingController();
  final _dateScrollController = ScrollController();

  List<AttendanceRecord> _records = [];
  bool _isLoading = true;
  String? _loadError;

  List<Staff> _activeStaff = [];
  bool _isLoadingStaff = true;

  List<Location> _locations = [];
  int? _locationFilter;

  DateTime _selectedDate = _dateOnly(DateTime.now());
  String? _statusFilter;

  bool get _isSearching => _searchController.text.trim().isNotEmpty;

  /// Search mode filters real backend-recorded punch statuses; roster mode
  /// filters the roster's own computed status (see _RosterRow.status).
  List<DropdownMenuItem<String?>> get _statusFilterItems {
    if (_isSearching) {
      return const [
        DropdownMenuItem(value: null, child: Text('All Status')),
        DropdownMenuItem(value: 'on_time', child: Text('On Time')),
        DropdownMenuItem(value: 'late', child: Text('Late')),
        DropdownMenuItem(value: 'early_leave', child: Text('Early Leave')),
        DropdownMenuItem(value: 'overtime', child: Text('Overtime')),
        DropdownMenuItem(value: 'on_break', child: Text('On Break')),
      ];
    }

    return const [
      DropdownMenuItem(value: null, child: Text('All Status')),
      DropdownMenuItem(value: 'not_checked_in', child: Text('Not Checked In')),
      DropdownMenuItem(value: 'on_break', child: Text('On Break')),
      DropdownMenuItem(
        value: 'currently_working',
        child: Text('Currently Working'),
      ),
      DropdownMenuItem(value: 'present', child: Text('Present')),
      DropdownMenuItem(
        value: 'missed_punch_out',
        child: Text('Missed Punch Out'),
      ),
      DropdownMenuItem(value: 'absent', child: Text('Absent')),
      DropdownMenuItem(value: 'not_applicable', child: Text('N/A')),
    ];
  }

  @override
  void initState() {
    super.initState();
    _loadStaff();
    _load();
    _loadLocations();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_dateScrollController.hasClients) {
        _dateScrollController.jumpTo(
          _dateScrollController.position.maxScrollExtent,
        );
      }
    });
  }

  Future<void> _loadLocations() async {
    try {
      final locations = await _locationApiService.getLocations();
      if (!mounted) return;
      setState(() => _locations = locations);
    } catch (_) {
      // The location filter is a convenience — leave it unavailable on failure.
    }
  }

  void _onLocationFilterChanged(int? locationId) {
    setState(() => _locationFilter = locationId);
    _loadStaff();
    _load();
  }

  @override
  void dispose() {
    _searchController.dispose();
    _dateScrollController.dispose();
    super.dispose();
  }

  Future<void> _loadStaff() async {
    try {
      final page = await _staffApiService.getStaffList(
        status: 'active',
        locationId: _locationFilter,
        perPage: 100,
      );
      if (!mounted) return;
      setState(() {
        _activeStaff = page.items;
        _isLoadingStaff = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _isLoadingStaff = false);
    }
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });

    final searching = _isSearching;
    try {
      final records = await _apiService.list(
        search: searching ? _searchController.text.trim() : null,
        status: searching ? _statusFilter : null,
        dateFrom: searching ? null : _selectedDate,
        dateTo: searching ? null : _selectedDate,
        locationId: _locationFilter,
      );
      if (!mounted) return;
      setState(() {
        _records = records;
        _isLoading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _loadError = e.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _loadError = 'Could not load attendance records. Please try again.';
      });
    }
  }

  AttendanceRecord? _findRecord(String staffCode, String type) {
    for (final record in _records) {
      if (record.staffCode == staffCode && record.type == type) {
        return record;
      }
    }
    return null;
  }

  List<AttendanceRecord> _recordsForStaff(String staffCode) {
    final records = _records
        .where((record) => record.staffCode == staffCode)
        .toList();
    records.sort((a, b) => a.recordedAt.compareTo(b.recordedAt));
    return records;
  }

  void _selectDate(DateTime date) {
    setState(() => _selectedDate = date);
    _load();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime.now().subtract(const Duration(days: 365)),
      lastDate: _dateOnly(DateTime.now()),
      initialDate: _selectedDate,
    );
    if (picked == null) return;
    _selectDate(_dateOnly(picked));
  }

  void _viewPhoto(String url) {
    showDialog<void>(
      context: context,
      builder: (context) => Dialog(
        backgroundColor: Colors.black,
        insetPadding: const EdgeInsets.all(AppSpacing.lg),
        child: Stack(
          children: [
            InteractiveViewer(child: Image.network(url, fit: BoxFit.contain)),
            Positioned(
              top: AppSpacing.sm,
              right: AppSpacing.sm,
              child: IconButton(
                onPressed: () => Navigator.of(context).pop(),
                icon: const Icon(Icons.close, color: AppColors.onPrimary),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// Admin-entered check-out for a row whose session was left open — a
  /// past "Missed Punch Out" day, or ending today's still-active session
  /// early. Collects a date + time, then closes the open session via the
  /// new endpoint and reloads.
  Future<void> _setCheckout(_RosterRow row) async {
    final today = _dateOnly(DateTime.now());
    final isToday = _isSameDay(row.viewedDate, today);

    final date = await showDatePicker(
      context: context,
      initialDate: row.viewedDate,
      firstDate: row.viewedDate,
      lastDate: today,
    );
    if (date == null || !mounted) return;

    final time = await showTimePicker(
      context: context,
      initialTime: isToday
          ? TimeOfDay.now()
          : const TimeOfDay(hour: 18, minute: 0),
    );
    if (time == null || !mounted) return;

    final recordedAt = DateTime(
      date.year,
      date.month,
      date.day,
      time.hour,
      time.minute,
    );

    try {
      await _apiService.setAdminCheckout(
        staffId: row.staffId,
        recordedAt: recordedAt,
      );
      if (!mounted) return;
      SnackbarUtils.showSuccess(context, 'Check-out recorded');
      _load();
    } on ApiValidationException catch (e) {
      if (!mounted) return;
      SnackbarUtils.showError(context, e.firstMessage);
    } on ApiException catch (e) {
      if (!mounted) return;
      SnackbarUtils.showError(context, e.message);
    } catch (_) {
      if (!mounted) return;
      SnackbarUtils.showError(
        context,
        'Could not record the check-out. Please try again.',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: EdgeInsets.zero,
        children: [
          Padding(
            padding:
                ResponsiveUtils.screenPadding(context) +
                const EdgeInsets.only(top: AppSpacing.md),
            child: _buildStatsRow(context),
          ),
          Padding(
            padding:
                ResponsiveUtils.screenPadding(context) +
                const EdgeInsets.symmetric(vertical: AppSpacing.md),
            child: _buildToolbar(context),
          ),
          Padding(
            padding:
                ResponsiveUtils.screenPadding(context) +
                const EdgeInsets.only(bottom: AppSpacing.xl),
            child: _buildBody(context),
          ),
        ],
      ),
    );
  }

  Widget _buildStatsRow(BuildContext context) {
    final total = _records.length;
    final checkedIn = _records.where((r) => r.isCheckIn).length;
    final late = _records.where((r) => r.status == 'late').length;

    final cards = [
      _StatCard(
        label: 'TOTAL PUNCHES',
        value: '$total',
        caption: _statsCaption,
        icon: Icons.fingerprint,
        iconBackground: AppColors.surfaceHighlight,
        iconColor: AppColors.primary,
      ),
      _StatCard(
        label: 'CHECKED IN',
        value: '$checkedIn',
        caption: 'Check-ins recorded',
        icon: Icons.login,
        iconBackground: AppColors.onDutyBackground,
        iconColor: AppColors.onDutyText,
      ),
      _StatCard(
        label: 'LATE',
        value: '$late',
        caption: 'Late arrivals',
        icon: Icons.schedule,
        iconBackground: AppColors.breakBackground,
        iconColor: AppColors.breakText,
      ),
    ];

    if (ResponsiveUtils.isMobile(context)) {
      return Column(
        children: [
          for (final card in cards) ...[
            card,
            const SizedBox(height: AppSpacing.sm),
          ],
        ],
      );
    }

    return Row(
      children: [
        for (var i = 0; i < cards.length; i++) ...[
          Expanded(child: cards[i]),
          if (i != cards.length - 1) const SizedBox(width: AppSpacing.sm),
        ],
      ],
    );
  }

  String get _statsCaption {
    if (_isSearching) return 'All matching records';
    return _dateHeaderLabel(_selectedDate);
  }

  Widget _buildToolbar(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: _searchController,
                onChanged: (_) {
                  setState(() {});
                  _load();
                },
                autocorrect: false,
                decoration: const InputDecoration(
                  hintText: 'Search by staff name or code...',
                  prefixIcon: Icon(Icons.search),
                ),
              ),
            ),
            if (_locations.length > 1) ...[
              const SizedBox(width: AppSpacing.sm),
              DropdownButtonHideUnderline(
                child: DropdownButton<int?>(
                  value: _locationFilter,
                  borderRadius: BorderRadius.circular(AppRadius.base),
                  hint: const Text('All Locations'),
                  items: [
                    const DropdownMenuItem(
                      value: null,
                      child: Text('All Locations'),
                    ),
                    const DropdownMenuItem(
                      value: multiLocationFilterId,
                      child: Text('Both Locations'),
                    ),
                    for (final location in _locations)
                      DropdownMenuItem(
                        value: location.id,
                        child: Text(location.name),
                      ),
                  ],
                  onChanged: _onLocationFilterChanged,
                ),
              ),
            ],
            const SizedBox(width: AppSpacing.sm),
            DropdownButtonHideUnderline(
              child: DropdownButton<String?>(
                // Search mode filters real backend-recorded punch statuses;
                // roster mode filters the roster's own computed status
                // (see _RosterRow.status) — different vocabularies, so the
                // selected value is cleared if it doesn't belong to
                // whichever list is currently showing.
                value:
                    _statusFilterItems.any(
                      (item) => item.value == _statusFilter,
                    )
                    ? _statusFilter
                    : null,
                borderRadius: BorderRadius.circular(AppRadius.base),
                hint: const Text('All Status'),
                items: _statusFilterItems,
                onChanged: (value) {
                  setState(() => _statusFilter = value);
                  _load();
                },
              ),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.md),
        if (_isSearching)
          Text(
            'Showing matches across all dates',
            style: AppTypography.bodySm(color: AppColors.textMuted),
          )
        else
          _buildDateSwiper(context),
      ],
    );
  }

  Widget _buildDateSwiper(BuildContext context) {
    final today = _dateOnly(DateTime.now());
    final days = List.generate(
      _dateSwiperDays,
      (i) => today.subtract(Duration(days: _dateSwiperDays - 1 - i)),
    );

    return Row(
      children: [
        IconButton(
          onPressed: _pickDate,
          icon: const Icon(Icons.calendar_month, color: AppColors.primary),
        ),
        Expanded(
          child: SizedBox(
            height: 92,
            child: ListView.separated(
              controller: _dateScrollController,
              scrollDirection: Axis.horizontal,
              itemCount: days.length,
              separatorBuilder: (context, index) =>
                  const SizedBox(width: AppSpacing.sm),
              itemBuilder: (context, index) {
                final date = days[index];
                return _DateChip(
                  date: date,
                  selected: _isSameDay(date, _selectedDate),
                  onTap: () => _selectDate(date),
                );
              },
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildBody(BuildContext context) {
    if ((_isLoading && _records.isEmpty) ||
        (!_isSearching && _isLoadingStaff)) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpacing.xl * 2),
        child: Center(child: CircularProgressIndicator()),
      );
    }

    if (_loadError != null && _records.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
        child: Column(
          children: [
            Text(
              _loadError!,
              textAlign: TextAlign.center,
              style: AppTypography.bodyLg(color: AppColors.error),
            ),
            const SizedBox(height: AppSpacing.lg),
            ElevatedButton(onPressed: _load, child: const Text('Retry')),
          ],
        ),
      );
    }

    if (!_isSearching) {
      return _buildRoster(context);
    }

    return _buildSearchResults(context);
  }

  Widget _buildRoster(BuildContext context) {
    var rows = _activeStaff
        .map(
          (staff) => _RosterRow(
            staffId: staff.id,
            name: staff.fullName,
            code: staff.staffCode,
            viewedDate: _selectedDate,
            joiningDate: DateTime.parse(staff.joiningDate),
            checkIn: _findRecord(staff.staffCode, 'check_in'),
            checkOut: _findRecord(staff.staffCode, 'check_out'),
            allRecords: _recordsForStaff(staff.staffCode),
          ),
        )
        .toList();

    if (_statusFilter != null) {
      rows = rows.where((row) => row.status == _statusFilter).toList();
    }

    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
        child: Column(
          children: [
            const Icon(
              Icons.person_search_outlined,
              size: 48,
              color: AppColors.textMuted,
            ),
            const SizedBox(height: AppSpacing.md),
            Text(
              'No staff match this filter',
              textAlign: TextAlign.center,
              style: AppTypography.headlineSm(color: AppColors.textPrimary),
            ),
          ],
        ),
      );
    }

    return _RosterTable(
      rows: rows,
      onViewPhoto: _viewPhoto,
      onSetCheckout: _setCheckout,
    );
  }

  Widget _buildSearchResults(BuildContext context) {
    if (_records.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
        child: Column(
          children: [
            const Icon(
              Icons.person_search_outlined,
              size: 48,
              color: AppColors.textMuted,
            ),
            const SizedBox(height: AppSpacing.md),
            Text(
              'No attendance records found',
              style: AppTypography.headlineSm(color: AppColors.textPrimary),
            ),
            const SizedBox(height: AppSpacing.xs),
            Text(
              'Try a different search term or filter.',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMd(color: AppColors.textSecondary),
            ),
          ],
        ),
      );
    }

    final grouped = <String, List<AttendanceRecord>>{};
    for (final record in _records) {
      final label = _dateHeaderLabel(record.recordedAt.toLocal());
      grouped.putIfAbsent(label, () => []).add(record);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final entry in grouped.entries) ...[
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: Text(
              entry.key,
              style: AppTypography.labelLg(color: AppColors.textMuted),
            ),
          ),
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.lg),
            child: _RosterTable(
              rows: _pairRecordsByStaff(entry.value),
              onViewPhoto: _viewPhoto,
              onSetCheckout: _setCheckout,
            ),
          ),
        ],
      ],
    );
  }

  /// Pairs same-day check-in/check-out punches per staff member into roster
  /// rows, matching the table layout the Today view already uses.
  List<_RosterRow> _pairRecordsByStaff(List<AttendanceRecord> records) {
    final byStaffCode = <String, List<AttendanceRecord>>{};
    for (final record in records) {
      byStaffCode.putIfAbsent(record.staffCode, () => []).add(record);
    }

    AttendanceRecord? firstOfType(List<AttendanceRecord> records, String type) {
      for (final record in records) {
        if (record.type == type) return record;
      }
      return null;
    }

    return byStaffCode.values.map((staffRecords) {
      final first = staffRecords.first;
      final sorted = staffRecords.toList()
        ..sort((a, b) => a.recordedAt.compareTo(b.recordedAt));
      return _RosterRow(
        staffId: first.staffId,
        name: first.staffFullName,
        code: first.staffCode,
        viewedDate: first.recordedAt.toLocal(),
        checkIn: firstOfType(staffRecords, 'check_in'),
        checkOut: firstOfType(staffRecords, 'check_out'),
        allRecords: sorted,
      );
    }).toList();
  }

  String _dateHeaderLabel(DateTime date) {
    final today = _dateOnly(DateTime.now());
    final yesterday = today.subtract(const Duration(days: 1));
    final d = _dateOnly(date);

    if (d == today) return 'Today';
    if (d == yesterday) return 'Yesterday';
    return DateTimeUtils.formatApiDate(DateTimeUtils.toApiDate(d));
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({
    required this.label,
    required this.value,
    required this.caption,
    required this.icon,
    required this.iconBackground,
    required this.iconColor,
  });

  final String label;
  final String value;
  final String caption;
  final IconData icon;
  final Color iconBackground;
  final Color iconColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: AppTypography.labelSm(color: AppColors.textMuted),
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(
                  value,
                  style: AppTypography.displayLgMobile(
                    color: AppColors.textPrimary,
                  ),
                ),
                Text(
                  caption,
                  style: AppTypography.bodySm(color: AppColors.textMuted),
                ),
              ],
            ),
          ),
          Container(
            width: 44,
            height: 44,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: iconBackground,
              borderRadius: BorderRadius.circular(AppRadius.base),
            ),
            child: Icon(icon, color: iconColor),
          ),
        ],
      ),
    );
  }
}

class _DateChip extends StatelessWidget {
  const _DateChip({
    required this.date,
    required this.selected,
    required this.onTap,
  });

  final DateTime date;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final isToday = _isSameDay(date, _dateOnly(DateTime.now()));

    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 68,
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
        decoration: BoxDecoration(
          color: selected ? AppColors.primary : AppColors.surfaceInput,
          borderRadius: BorderRadius.circular(AppRadius.base),
          border: Border.all(
            color: selected ? AppColors.primary : AppColors.border,
          ),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              isToday ? 'TODAY' : DateTimeUtils.formatWeekdayShort(date),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: AppTypography.labelMd(
                color: selected ? AppColors.onPrimary : AppColors.textMuted,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              '${date.day}',
              style: AppTypography.headlineSm(
                color: selected ? AppColors.onPrimary : AppColors.textPrimary,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (label, background, textColor) = switch (status) {
      'not_checked_in' => (
        'Not Checked In',
        AppColors.offDutyBackground,
        AppColors.offDutyText,
      ),
      'on_break' => (
        'On Break',
        AppColors.tertiary.withValues(alpha: 0.15),
        AppColors.tertiary,
      ),
      'currently_working' => (
        'Currently Working',
        AppColors.onDutyBackground,
        AppColors.onDutyText,
      ),
      'missed_punch_out' => (
        'Missed Punch Out',
        AppColors.breakBackground,
        AppColors.breakText,
      ),
      'absent' => (
        'Absent',
        AppColors.errorContainer,
        AppColors.onErrorContainer,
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
      child: Text(
        label,
        textAlign: TextAlign.center,
        style: AppTypography.labelSm(color: textColor),
      ),
    );
  }
}

class _RosterRow {
  const _RosterRow({
    required this.staffId,
    required this.name,
    required this.code,
    required this.viewedDate,
    this.joiningDate,
    this.checkIn,
    this.checkOut,
    this.allRecords = const [],
  });

  final int staffId;
  final String name;
  final String code;

  /// The calendar date this row represents — the selected date on the live
  /// roster, or the record's own date in search results. Used to tell
  /// "hasn't checked in yet today" apart from "didn't show up that day".
  final DateTime viewedDate;

  /// The staff member's joining date, when known (only available from the
  /// live roster, not search results) — a day before this is "before they
  /// were even hired", not an absence.
  final DateTime? joiningDate;

  final AttendanceRecord? checkIn;
  final AttendanceRecord? checkOut;

  /// Every one of today's records for this staff member, chronological —
  /// used to detect break state/duration without disturbing the
  /// first-check-in/first-check-out pairing above.
  final List<AttendanceRecord> allRecords;

  bool get isOnBreak => allRecords.isNotEmpty && allRecords.last.isBreakStart;

  String get status {
    final today = _dateOnly(DateTime.now());
    final isPastDay = _dateOnly(viewedDate).isBefore(today);

    if (checkIn == null) {
      final joined = joiningDate;
      if (joined != null && _dateOnly(viewedDate).isBefore(_dateOnly(joined))) {
        return 'not_applicable';
      }
      return isPastDay ? 'absent' : 'not_checked_in';
    }

    // "Currently working" / "on break" only make sense for today — once the
    // day has passed, an open session (no check-out, or stuck mid-break)
    // means the staff member simply never punched out, not that they're
    // still clocked in.
    if (isPastDay) {
      return checkOut == null ? 'missed_punch_out' : 'present';
    }
    if (isOnBreak) return 'on_break';
    if (checkOut == null) return 'currently_working';
    return 'present';
  }

  /// How many calendar days after check-in the check-out landed on, e.g. 1
  /// for an overnight shift that clocks out after midnight. Null when there
  /// isn't a check-in/check-out pair or they fall on the same day.
  int? get checkOutDayOffset {
    if (checkIn == null || checkOut == null) return null;
    final inDate = _dateOnly(checkIn!.recordedAt.toLocal());
    final outDate = _dateOnly(checkOut!.recordedAt.toLocal());
    final offset = outDate.difference(inDate).inDays;
    return offset > 0 ? offset : null;
  }

  /// Time worked between check-in and check-out, e.g. "8h 3m". Null until
  /// the staff member has actually punched out.
  String? get totalHoursLabel {
    if (checkIn == null || checkOut == null) return null;
    final diff = checkOut!.recordedAt.difference(checkIn!.recordedAt);
    return diff.inMinutes > 0 ? _formatDuration(diff) : null;
  }

  /// Total break time taken today, e.g. "15m". Sums every completed
  /// break_start→break_end pair, plus the time elapsed so far if currently
  /// on an open break. Null when there were no breaks today.
  String? get breakTimeLabel {
    if (allRecords.isEmpty) return null;

    var total = Duration.zero;
    DateTime? openBreakStart;

    for (final record in allRecords) {
      if (record.isBreakStart) {
        openBreakStart = record.recordedAt;
      } else if (record.isBreakEnd && openBreakStart != null) {
        total += record.recordedAt.difference(openBreakStart);
        openBreakStart = null;
      }
    }

    if (openBreakStart != null) {
      total += DateTime.now().toUtc().difference(openBreakStart);
    }

    return total.inMinutes > 0 ? _formatDuration(total) : null;
  }
}

class _RosterTable extends StatelessWidget {
  const _RosterTable({
    required this.rows,
    required this.onViewPhoto,
    required this.onSetCheckout,
  });

  final List<_RosterRow> rows;
  final ValueChanged<String> onViewPhoto;
  final ValueChanged<_RosterRow> onSetCheckout;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        children: [
          _buildHeaderRow(),
          for (var i = 0; i < rows.length; i++)
            _RosterTableRow(
              row: rows[i],
              isLast: i == rows.length - 1,
              onViewPhoto: onViewPhoto,
              onSetCheckout: onSetCheckout,
            ),
        ],
      ),
    );
  }

  Widget _buildHeaderRow() {
    final style = AppTypography.labelSm(color: AppColors.textMuted);

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.sm,
      ),
      decoration: const BoxDecoration(
        color: AppColors.surfaceInput,
        border: Border(bottom: BorderSide(color: AppColors.border)),
      ),
      child: Row(
        children: [
          Expanded(
            flex: _rosterStaffFlex,
            child: Text('STAFF MEMBER', style: style),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            flex: _rosterTimeFlex,
            child: Text(
              'CHECK IN',
              textAlign: TextAlign.center,
              style: style,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterTimeFlex,
            child: Text(
              'CHECK OUT',
              textAlign: TextAlign.center,
              style: style,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterHoursFlex,
            child: Text(
              'TOTAL HOURS',
              textAlign: TextAlign.center,
              style: style,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterBreakFlex,
            child: Text(
              'BREAK TIME',
              textAlign: TextAlign.center,
              style: style,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterStatusFlex,
            child: Text('STATUS', textAlign: TextAlign.center, style: style),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            flex: _rosterActionFlex,
            child: Text(
              'PHOTO',
              textAlign: TextAlign.center,
              style: style,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ],
      ),
    );
  }
}

class _RosterTableRow extends StatelessWidget {
  const _RosterTableRow({
    required this.row,
    required this.isLast,
    required this.onViewPhoto,
    required this.onSetCheckout,
  });

  final _RosterRow row;
  final bool isLast;
  final ValueChanged<String> onViewPhoto;
  final ValueChanged<_RosterRow> onSetCheckout;

  String _initialsFor(String fullName) {
    final words = fullName.trim().split(RegExp(r'\s+'));
    final letters = words.where((w) => w.isNotEmpty).map((w) => w[0]).take(2);
    final initials = letters.join();
    return initials.isEmpty ? '?' : initials.toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final photoUrl = row.checkOut?.photoUrl ?? row.checkIn?.photoUrl;

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.md,
      ),
      decoration: BoxDecoration(
        border: isLast
            ? null
            : const Border(bottom: BorderSide(color: AppColors.border)),
      ),
      child: Row(
        children: [
          Expanded(
            flex: _rosterStaffFlex,
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  alignment: Alignment.center,
                  decoration: const BoxDecoration(
                    color: AppColors.surfaceHighlight,
                    shape: BoxShape.circle,
                  ),
                  child: Text(
                    _initialsFor(row.name),
                    style: AppTypography.labelMd(color: AppColors.primary),
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        row.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.titleMd(
                          color: AppColors.textPrimary,
                        ),
                      ),
                      Text(
                        row.code,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.labelMd(
                          color: AppColors.textMuted,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            flex: _rosterTimeFlex,
            child: Center(
              child: row.checkIn == null
                  ? Text(
                      '—',
                      style: AppTypography.bodyMd(color: AppColors.textMuted),
                    )
                  : Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          DateTimeUtils.formatTime(
                            row.checkIn!.recordedAt.toLocal(),
                          ),
                          style: AppTypography.labelLg(
                            color: AppColors.textPrimary,
                          ),
                        ),
                        const SizedBox(width: 4),
                        const Icon(
                          Icons.check_circle,
                          size: 14,
                          color: AppColors.onDutyText,
                        ),
                      ],
                    ),
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterTimeFlex,
            child: Center(
              child: row.checkOut == null
                  ? Text(
                      '—',
                      style: AppTypography.labelLg(color: AppColors.textMuted),
                    )
                  : RichText(
                      text: TextSpan(
                        style: AppTypography.labelLg(
                          color: AppColors.textPrimary,
                        ),
                        children: [
                          TextSpan(
                            text: DateTimeUtils.formatTime(
                              row.checkOut!.recordedAt.toLocal(),
                            ),
                          ),
                          if (row.checkOutDayOffset != null)
                            TextSpan(
                              text: ' (+${row.checkOutDayOffset})',
                              style: AppTypography.labelSm(
                                color: AppColors.breakText,
                              ),
                            ),
                        ],
                      ),
                    ),
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterHoursFlex,
            child: Center(
              child: Text(
                row.totalHoursLabel ?? '—',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppTypography.labelLg(
                  color: row.totalHoursLabel == null
                      ? AppColors.textMuted
                      : AppColors.textPrimary,
                ),
              ),
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterBreakFlex,
            child: Center(
              child: Text(
                row.breakTimeLabel ?? '—',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: AppTypography.labelLg(
                  color: row.breakTimeLabel == null
                      ? AppColors.textMuted
                      : AppColors.textPrimary,
                ),
              ),
            ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterStatusFlex,
            child: Center(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _StatusChip(status: row.status),
                  if (const {
                    'currently_working',
                    'on_break',
                    'missed_punch_out',
                  }.contains(row.status)) ...[
                    const SizedBox(width: AppSpacing.xs),
                    IconButton(
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(),
                      iconSize: 18,
                      tooltip: 'Set check-out time',
                      icon: const Icon(
                        Icons.edit_calendar_outlined,
                        color: AppColors.textMuted,
                      ),
                      onPressed: () => onSetCheckout(row),
                    ),
                  ],
                ],
              ),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            flex: _rosterActionFlex,
            child: Center(
              child: IconButton(
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(),
                icon: Icon(
                  Icons.image_outlined,
                  size: 20,
                  color: photoUrl == null
                      ? AppColors.textMuted
                      : AppColors.primary,
                ),
                onPressed: photoUrl == null
                    ? null
                    : () => onViewPhoto(photoUrl),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
