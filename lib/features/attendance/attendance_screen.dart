import 'package:flutter/material.dart';

import '../../core/business_timezone.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_radius.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_client.dart';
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
const int _rosterStatusFlex = 28;
const int _rosterActionFlex = 11;
const double _rosterMidGap = AppSpacing.md;

const int _dateSwiperDays = 21;

// Matches _DateChip's fixed width and the swiper's separatorBuilder gap —
// used to compute exactly where a given day sits, rather than relying on
// ListView's lazily-settled maxScrollExtent (unreliable on the very first
// post-frame callback).
const double _dateChipWidth = 68;
const double _dateChipGap = AppSpacing.sm;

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

/// One check-in/check-out pair within a day — a staff member can have more
/// than one (split shifts, multiple locations), so a roster row shows one
/// of these per session rather than a single pair.
class _Session {
  const _Session({required this.checkIn, this.checkOut});

  final AttendanceRecord checkIn;
  final AttendanceRecord? checkOut;

  /// How many calendar days after check-in the check-out landed on. Null
  /// when there's no check-out yet, or it falls on the same day.
  int? get checkOutDayOffset {
    final checkOut = this.checkOut;
    if (checkOut == null) return null;
    final inDate = _dateOnly(BusinessTimezone.from(checkIn.recordedAt));
    final outDate = _dateOnly(BusinessTimezone.from(checkOut.recordedAt));
    final offset = outDate.difference(inDate).inDays;
    return offset > 0 ? offset : null;
  }

  /// Null until this session has an actual check-out.
  Duration? get duration {
    final checkOut = this.checkOut;
    if (checkOut == null) return null;
    return checkOut.recordedAt.difference(checkIn.recordedAt);
  }
}

/// Pairs each check-in with the check-out that follows it, in
/// chronological order — mirrors `StaffReportService::sessionsFor()` on
/// the backend so the roster and the report agree. A trailing check-in
/// with no check-out yet (still working, or forgot to punch out) is
/// included with `checkOut: null`.
List<_Session> _sessionsFor(List<AttendanceRecord> records) {
  final sessions = <_Session>[];
  AttendanceRecord? openCheckIn;

  for (final record in records) {
    if (record.isCheckIn) {
      if (openCheckIn != null) sessions.add(_Session(checkIn: openCheckIn));
      openCheckIn = record;
    } else if (record.isCheckOut && openCheckIn != null) {
      sessions.add(_Session(checkIn: openCheckIn, checkOut: record));
      openCheckIn = null;
    }
  }

  if (openCheckIn != null) sessions.add(_Session(checkIn: openCheckIn));

  return sessions;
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

  /// Bumped on every `_load()` call so a slower, now-stale request (e.g. a
  /// full-text search that's still in flight when the search box is
  /// cleared a moment later) can't overwrite a newer one's results after
  /// it finally resolves.
  int _loadRequestId = 0;

  List<Staff> _activeStaff = [];
  bool _isLoadingStaff = true;

  List<Location> _locations = [];
  int? _locationFilter;

  DateTime _selectedDate = _dateOnly(BusinessTimezone.now());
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
    WidgetsBinding.instance.addPostFrameCallback(
      (_) => _scrollToSelectedDate(),
    );
  }

  /// Centers the selected date's chip in the swiper. Computes the target
  /// offset directly from the chip's known fixed width/gap instead of
  /// `maxScrollExtent`, which isn't reliably settled on the very first
  /// post-frame callback — a no-op if the date isn't in the visible
  /// `_dateSwiperDays`-day window (e.g. a far-past date picked via the
  /// calendar icon).
  void _scrollToSelectedDate() {
    if (!_dateScrollController.hasClients) return;

    final today = _dateOnly(BusinessTimezone.now());
    final index = _dateSwiperDays - 1 - today.difference(_selectedDate).inDays;
    if (index < 0 || index >= _dateSwiperDays) return;

    final chipStart = index * (_dateChipWidth + _dateChipGap);
    final viewportWidth = _dateScrollController.position.viewportDimension;
    final targetOffset = chipStart - (viewportWidth / 2) + (_dateChipWidth / 2);

    _dateScrollController.jumpTo(
      targetOffset.clamp(0.0, _dateScrollController.position.maxScrollExtent),
    );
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
    final requestId = ++_loadRequestId;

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
      if (!mounted || requestId != _loadRequestId) return;
      setState(() {
        _records = records;
        _isLoading = false;
      });
      // A pull-to-refresh reload can leave the date swiper's scroll offset
      // out of sync with the selected date (RefreshIndicator's overscroll
      // handling disturbs the nested horizontal ListView) — re-center it
      // every time fresh data lands rather than relying on it to hold its
      // position on its own.
      WidgetsBinding.instance.addPostFrameCallback(
        (_) => _scrollToSelectedDate(),
      );
    } on ApiException catch (e) {
      if (!mounted || requestId != _loadRequestId) return;
      setState(() {
        _isLoading = false;
        _loadError = e.message;
      });
    } catch (_) {
      if (!mounted || requestId != _loadRequestId) return;
      setState(() {
        _isLoading = false;
        _loadError = 'Could not load attendance records. Please try again.';
      });
    }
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
    WidgetsBinding.instance.addPostFrameCallback(
      (_) => _scrollToSelectedDate(),
    );
    _load();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      firstDate: BusinessTimezone.now().subtract(const Duration(days: 365)),
      lastDate: _dateOnly(BusinessTimezone.now()),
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
            InteractiveViewer(
              child: Image.network(
                url,
                fit: BoxFit.contain,
                headers: ApiClient.authHeaders,
              ),
            ),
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

  /// Full-screen sheet listing every session's check-in/check-out photo for
  /// a staff member, each with its time and location — one pair per
  /// session when they have more than one in a day.
  void _viewPhotos(_RosterRow row) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: AppColors.surfaceCard,
      // Material 3's bottom sheet caps itself at 640px wide by default on
      // large screens — this is a full admin screen, not a compact sheet,
      // so it should span the full width instead.
      constraints: const BoxConstraints(maxWidth: double.infinity),
      builder: (context) => _PhotoSheet(row: row, onViewPhoto: _viewPhoto),
    );
  }

  /// Admin-entered check-out for a row whose session was left open — a
  /// past "Missed Punch Out" day, or ending today's still-active session
  /// early. Collects a date + time, then closes the open session via the
  /// new endpoint and reloads.
  Future<void> _setCheckout(_RosterRow row) async {
    final today = _dateOnly(BusinessTimezone.now());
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
          ? TimeOfDay.fromDateTime(BusinessTimezone.now())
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
    // Stats + toolbar (including the date swiper) are a fixed header, not
    // part of the scrollable body — scrolling the roster below must never
    // be able to disturb the swiper's position or its selected-date
    // highlight, which repeatedly happened when everything shared one
    // scrollable.
    return Column(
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
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              padding:
                  ResponsiveUtils.screenPadding(context) +
                  const EdgeInsets.only(bottom: AppSpacing.xl),
              children: [_buildBody(context)],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildStatsRow(BuildContext context) {
    final total = _records.length;
    final checkedIn = _records.where((r) => r.isCheckIn).length;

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
        label: 'CURRENTLY WORKING',
        value: '$_currentlyWorkingCount',
        caption: 'Checked in, not on break',
        icon: Icons.work_outline,
        iconBackground: AppColors.onDutyBackground,
        iconColor: AppColors.onDutyText,
      ),
      _StatCard(
        label: 'ON BREAK',
        value: '$_onBreakCount',
        caption: 'Currently on break',
        icon: Icons.free_breakfast,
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

    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (var i = 0; i < cards.length; i++) ...[
            Expanded(child: cards[i]),
            if (i != cards.length - 1) const SizedBox(width: AppSpacing.sm),
          ],
        ],
      ),
    );
  }

  String get _statsCaption {
    if (_isSearching) return 'All matching records';
    return _dateHeaderLabel(_selectedDate);
  }

  /// Each staff member's most recent record within the viewed range.
  List<AttendanceRecord> get _latestRecordByStaff {
    final byStaff = <String, List<AttendanceRecord>>{};
    for (final record in _records) {
      byStaff.putIfAbsent(record.staffCode, () => []).add(record);
    }

    return [
      for (final records in byStaff.values)
        (records.toList()..sort((a, b) => a.recordedAt.compareTo(b.recordedAt)))
            .last,
    ];
  }

  /// Staff whose most recent record for the viewed range is a `break_start`
  /// with no `break_end` after it yet.
  int get _onBreakCount =>
      _latestRecordByStaff.where((r) => r.isBreakStart).length;

  /// Staff who are checked in with an open session (not on break, not
  /// checked out) as of their most recent record for the viewed range.
  int get _currentlyWorkingCount =>
      _latestRecordByStaff.where((r) => r.isCheckIn || r.isBreakEnd).length;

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
        // Both branches stay in the children list at a fixed position
        // (toggled via Visibility, never added/removed) so Flutter's
        // positional reconciliation never tears down and recreates the
        // swiper's ListView — that would silently reset its scroll offset
        // to 0 every time a search is cleared.
        Visibility(
          visible: _isSearching,
          maintainState: true,
          child: Text(
            'Showing matches across all dates',
            style: AppTypography.bodySm(color: AppColors.textMuted),
          ),
        ),
        Visibility(
          visible: !_isSearching,
          maintainState: true,
          child: _buildDateSwiper(context),
        ),
      ],
    );
  }

  Widget _buildDateSwiper(BuildContext context) {
    final today = _dateOnly(BusinessTimezone.now());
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
      onViewPhoto: _viewPhotos,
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
      final label = _dateHeaderLabel(BusinessTimezone.from(record.recordedAt));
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
              onViewPhoto: _viewPhotos,
              onSetCheckout: _setCheckout,
            ),
          ),
        ],
      ],
    );
  }

  /// Groups same-day punches per staff member into roster rows, matching
  /// the table layout the Today view already uses — session pairing
  /// happens inside `_RosterRow.sessions`.
  List<_RosterRow> _pairRecordsByStaff(List<AttendanceRecord> records) {
    final byStaffCode = <String, List<AttendanceRecord>>{};
    for (final record in records) {
      byStaffCode.putIfAbsent(record.staffCode, () => []).add(record);
    }

    return byStaffCode.values.map((staffRecords) {
      final first = staffRecords.first;
      final sorted = staffRecords.toList()
        ..sort((a, b) => a.recordedAt.compareTo(b.recordedAt));
      return _RosterRow(
        staffId: first.staffId,
        name: first.staffFullName,
        code: first.staffCode,
        viewedDate: BusinessTimezone.from(first.recordedAt),
        allRecords: sorted,
      );
    }).toList();
  }

  String _dateHeaderLabel(DateTime date) {
    final today = _dateOnly(BusinessTimezone.now());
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
    final isToday = _isSameDay(date, _dateOnly(BusinessTimezone.now()));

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

  /// Every one of this day's records for this staff member, chronological.
  final List<AttendanceRecord> allRecords;

  /// This day's check-in/check-out pairs — a staff member can have more
  /// than one (split shifts, multiple locations).
  List<_Session> get sessions => _sessionsFor(allRecords);

  bool get isOnBreak => allRecords.isNotEmpty && allRecords.last.isBreakStart;

  String get status {
    final today = _dateOnly(BusinessTimezone.now());
    final isPastDay = _dateOnly(viewedDate).isBefore(today);
    final sessions = this.sessions;

    if (sessions.isEmpty) {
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
    final lastSession = sessions.last;
    if (isPastDay) {
      return lastSession.checkOut == null ? 'missed_punch_out' : 'present';
    }
    if (isOnBreak) return 'on_break';
    if (lastSession.checkOut == null) return 'currently_working';
    return 'present';
  }

  /// Sum of every completed session's duration this day, e.g. "8h 3m".
  /// Null until at least one session has been completed.
  String? get totalHoursLabel {
    final durations = sessions
        .map((session) => session.duration)
        .whereType<Duration>();
    if (durations.isEmpty) return null;
    final total = durations.reduce((a, b) => a + b);
    return total.inMinutes > 0 ? _formatDuration(total) : null;
  }

  /// Total break time taken this day, e.g. "15m". Sums every completed
  /// break_start→break_end pair, plus the time elapsed so far if currently
  /// on an open break. Null when there were no breaks this day, or when
  /// there's no session at all for this day — a break record can still
  /// land on "today" for an overnight shift that checked in the day
  /// before, but that break belongs to the day the shift actually started,
  /// not this one.
  String? get breakTimeLabel {
    if (sessions.isEmpty || allRecords.isEmpty) return null;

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
      total += BusinessTimezone.now().difference(openBreakStart);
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
  final ValueChanged<_RosterRow> onViewPhoto;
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
  final ValueChanged<_RosterRow> onViewPhoto;
  final ValueChanged<_RosterRow> onSetCheckout;

  String _initialsFor(String fullName) {
    final words = fullName.trim().split(RegExp(r'\s+'));
    final letters = words.where((w) => w.isNotEmpty).map((w) => w[0]).take(2);
    final initials = letters.join();
    return initials.isEmpty ? '?' : initials.toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final sessions = row.sessions;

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
            child: row.sessions.isEmpty
                ? Center(
                    child: Text(
                      '—',
                      style: AppTypography.bodyMd(color: AppColors.textMuted),
                    ),
                  )
                : Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      for (final session in row.sessions)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 2),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                DateTimeUtils.formatTime(
                                  BusinessTimezone.from(
                                    session.checkIn.recordedAt,
                                  ),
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
                    ],
                  ),
          ),
          const SizedBox(width: _rosterMidGap),
          Expanded(
            flex: _rosterTimeFlex,
            child: row.sessions.isEmpty
                ? Center(
                    child: Text(
                      '—',
                      style: AppTypography.labelLg(color: AppColors.textMuted),
                    ),
                  )
                : Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      for (final session in row.sessions)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 2),
                          child: session.checkOut == null
                              ? Text(
                                  '—',
                                  style: AppTypography.labelLg(
                                    color: AppColors.textMuted,
                                  ),
                                )
                              : RichText(
                                  text: TextSpan(
                                    style: AppTypography.labelLg(
                                      color: AppColors.textPrimary,
                                    ),
                                    children: [
                                      TextSpan(
                                        text: DateTimeUtils.formatTime(
                                          BusinessTimezone.from(
                                            session.checkOut!.recordedAt,
                                          ),
                                        ),
                                      ),
                                      if (session.checkOutDayOffset != null)
                                        TextSpan(
                                          text:
                                              ' (+${session.checkOutDayOffset})',
                                          style: AppTypography.labelSm(
                                            color: AppColors.breakText,
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                        ),
                    ],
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
              // Wrap (not Row) so a long status label + the check-out icon
              // drop to a second line instead of overflowing the column on
              // narrower screens.
              child: Wrap(
                alignment: WrapAlignment.center,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: AppSpacing.xs,
                runSpacing: 2,
                children: [
                  _StatusChip(status: row.status),
                  if (const {
                    'currently_working',
                    'on_break',
                    'missed_punch_out',
                  }.contains(row.status))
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
                  color: sessions.isEmpty
                      ? AppColors.textMuted
                      : AppColors.primary,
                ),
                onPressed: sessions.isEmpty ? null : () => onViewPhoto(row),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Full-screen white sheet listing every session's check-in/check-out
/// photo, time, and location for a staff member — one pair per session
/// when they have more than one (split shifts, multiple locations).
class _PhotoSheet extends StatelessWidget {
  const _PhotoSheet({required this.row, required this.onViewPhoto});

  final _RosterRow row;
  final ValueChanged<String> onViewPhoto;

  String _dateTimeLabel(AttendanceRecord record) {
    final local = BusinessTimezone.from(record.recordedAt);
    return '${DateTimeUtils.formatDayDate(local)} · ${DateTimeUtils.formatTime(local)}';
  }

  @override
  Widget build(BuildContext context) {
    final sessions = row.sessions;

    return SafeArea(
      child: SizedBox(
        height: MediaQuery.of(context).size.height * 0.92,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.md,
                AppSpacing.sm,
                AppSpacing.md,
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          row.name,
                          style: AppTypography.headlineSm(
                            color: AppColors.textPrimary,
                          ),
                        ),
                        Text(
                          row.code,
                          style: AppTypography.bodySm(
                            color: AppColors.textMuted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.of(context).pop(),
                    icon: const Icon(Icons.close),
                  ),
                ],
              ),
            ),
            const Divider(height: 1),
            Expanded(
              child: sessions.isEmpty
                  ? Center(
                      child: Text(
                        'No punches to show.',
                        style: AppTypography.bodyMd(color: AppColors.textMuted),
                      ),
                    )
                  // The sheet itself spans the full screen width, but the
                  // photo grid is capped and centered so thumbnails don't
                  // stretch into oversized squares on wide screens.
                  : Center(
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 900),
                        child: ListView.separated(
                          padding: const EdgeInsets.all(AppSpacing.lg),
                          itemCount: sessions.length,
                          separatorBuilder: (context, index) =>
                              const SizedBox(height: AppSpacing.lg),
                          itemBuilder: (context, index) {
                            final session = sessions[index];
                            return Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                if (sessions.length > 1) ...[
                                  Text(
                                    'Session ${index + 1}',
                                    style: AppTypography.labelMd(
                                      color: AppColors.textMuted,
                                    ),
                                  ),
                                  const SizedBox(height: AppSpacing.sm),
                                ],
                                Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Expanded(
                                      child: _PunchPhotoCard(
                                        label: 'Check In',
                                        record: session.checkIn,
                                        dateTimeLabel: _dateTimeLabel(
                                          session.checkIn,
                                        ),
                                        onViewPhoto: onViewPhoto,
                                      ),
                                    ),
                                    const SizedBox(width: AppSpacing.md),
                                    Expanded(
                                      child: _PunchPhotoCard(
                                        label: 'Check Out',
                                        record: session.checkOut,
                                        dateTimeLabel: session.checkOut == null
                                            ? null
                                            : _dateTimeLabel(session.checkOut!),
                                        onViewPhoto: onViewPhoto,
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            );
                          },
                        ),
                      ),
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

class _PunchPhotoCard extends StatelessWidget {
  const _PunchPhotoCard({
    required this.label,
    required this.record,
    required this.dateTimeLabel,
    required this.onViewPhoto,
  });

  final String label;

  /// Null when this is a check-out slot with no check-out yet.
  final AttendanceRecord? record;
  final String? dateTimeLabel;
  final ValueChanged<String> onViewPhoto;

  @override
  Widget build(BuildContext context) {
    final photoUrl = record?.photoUrl;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppTypography.labelSm(color: AppColors.textMuted)),
        const SizedBox(height: AppSpacing.xs),
        AspectRatio(
          aspectRatio: 1,
          child: ClipRRect(
            borderRadius: BorderRadius.circular(AppRadius.base),
            child: GestureDetector(
              onTap: photoUrl == null ? null : () => onViewPhoto(photoUrl),
              child: Container(
                color: AppColors.surfaceInput,
                child: photoUrl == null
                    ? Icon(
                        record == null
                            ? Icons.remove_circle_outline
                            : Icons.image_not_supported_outlined,
                        color: AppColors.textMuted,
                      )
                    : Image.network(
                        photoUrl,
                        fit: BoxFit.cover,
                        headers: ApiClient.authHeaders,
                      ),
              ),
            ),
          ),
        ),
        const SizedBox(height: AppSpacing.xs),
        Text(
          dateTimeLabel ?? (record == null ? 'Missed Punch Out' : '—'),
          style: AppTypography.bodySm(color: AppColors.textSecondary),
        ),
        if (record?.locationName != null)
          Text(
            record!.locationName!,
            style: AppTypography.bodySm(color: AppColors.textMuted),
          ),
      ],
    );
  }
}
