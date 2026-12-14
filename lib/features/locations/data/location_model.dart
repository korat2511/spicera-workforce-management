/// Sentinel `location_id` filter value meaning "staff assigned to 2+
/// locations" — mirrors `Location::MULTI_FILTER_ID` on the backend. Never
/// collides with a real location id, since those are auto-increment
/// starting at 1.
const int multiLocationFilterId = -1;

class Location {
  const Location({
    required this.id,
    required this.name,
    this.streetAddress,
    this.suburb,
    this.state,
    this.postcode,
    this.status = 'active',
    this.staffCount,
  });

  factory Location.fromJson(Map<String, dynamic> json) {
    return Location(
      id: json['id'] as int,
      name: json['name'] as String,
      streetAddress: json['street_address'] as String?,
      suburb: json['suburb'] as String?,
      state: json['state'] as String?,
      postcode: json['postcode'] as String?,
      status: json['status'] as String? ?? 'active',
      staffCount: json['staff_count'] as int?,
    );
  }

  final int id;
  final String name;
  final String? streetAddress;
  final String? suburb;
  final String? state;
  final String? postcode;
  final String status;
  final int? staffCount;

  bool get isActive => status == 'active';

  String? get addressLabel {
    final parts = [
      streetAddress,
      suburb,
      state,
    ].where((part) => part != null && part.isNotEmpty).join(', ');
    return parts.isEmpty ? null : parts;
  }
}
