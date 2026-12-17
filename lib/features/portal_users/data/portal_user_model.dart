import '../../locations/data/location_model.dart';

const String portalRoleOwner = 'owner';
const String portalRoleShopAdmin = 'shop_admin';
const String portalRoleLocationManager = 'location_manager';

class PortalUser {
  const PortalUser({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    required this.status,
    this.locations = const [],
  });

  factory PortalUser.fromJson(Map<String, dynamic> json) {
    return PortalUser(
      id: json['id'] as int,
      name: json['name'] as String,
      email: json['email'] as String,
      role: json['role'] as String,
      status: json['status'] as String,
      locations:
          (json['locations'] as List?)
              ?.map(
                (location) =>
                    Location.fromJson(location as Map<String, dynamic>),
              )
              .toList() ??
          const [],
    );
  }

  final int id;
  final String name;
  final String email;

  /// 'shop_admin' or 'location_manager'.
  final String role;

  /// 'active' or 'inactive'.
  final String status;
  final List<Location> locations;

  bool get isActive => status == 'active';
  bool get isOwner => role == portalRoleOwner;
  bool get isLocationManager => role == portalRoleLocationManager;

  String get roleLabel {
    if (isOwner) return 'Owner';
    return isLocationManager ? 'Location Manager' : 'Shop Admin';
  }

  String get locationNames => locations.map((l) => l.name).join(', ');
}

class PortalUserListPage {
  const PortalUserListPage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  factory PortalUserListPage.fromJson(Map<String, dynamic> json) {
    final usersJson = json['portal_users'] as List;
    final pagination = json['pagination'] as Map<String, dynamic>;

    return PortalUserListPage(
      items: usersJson
          .map((item) => PortalUser.fromJson(item as Map<String, dynamic>))
          .toList(),
      currentPage: pagination['current_page'] as int,
      lastPage: pagination['last_page'] as int,
      total: pagination['total'] as int,
    );
  }

  final List<PortalUser> items;
  final int currentPage;
  final int lastPage;
  final int total;
}
