import 'package:timezone/data/latest.dart' as tz_data;
import 'package:timezone/timezone.dart' as tz;

/// The business's real operating timezone (Australia/Sydney), not the
/// device's. Every "today"/"now" boundary in the admin app must go through
/// this — using the device's local clock/locale instead has previously
/// caused attendance to look wrong when reviewing from a different
/// timezone (e.g. developing from India while the business runs in
/// Australia).
class BusinessTimezone {
  BusinessTimezone._();

  static bool _initialized = false;
  static tz.Location _current = tz.getLocation('Australia/Sydney');

  /// Must be called once before the app uses [now]/[from] — loads the IANA
  /// timezone database. Safe to call more than once.
  static void initialize() {
    if (_initialized) return;
    tz_data.initializeTimeZones();
    _initialized = true;
  }

  /// Sets the business's timezone from an IANA name (e.g. "Australia/
  /// Sydney") returned by the API. Falls back to the existing default if
  /// the name isn't recognized rather than throwing.
  static void set(String? ianaName) {
    if (ianaName == null || ianaName.isEmpty) return;
    try {
      _current = tz.getLocation(ianaName);
    } catch (_) {
      // Unknown zone — keep the existing default instead of crashing.
    }
  }

  static tz.Location get current => _current;

  /// The current moment in the business's timezone — use instead of
  /// `DateTime.now()` for any "today" boundary.
  static tz.TZDateTime now() => tz.TZDateTime.now(_current);

  /// Converts a UTC instant (e.g. a parsed API timestamp) into the
  /// business's timezone — use instead of `.toLocal()`.
  static tz.TZDateTime from(DateTime utcInstant) =>
      tz.TZDateTime.from(utcInstant, _current);
}
