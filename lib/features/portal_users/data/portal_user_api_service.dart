import '../../../core/network/api_client.dart';
import 'portal_user_model.dart';

class PortalUserApiService {
  const PortalUserApiService();

  Future<PortalUserListPage> getPortalUsers({
    String? search,
    String? role,
    int page = 1,
    int perPage = 50,
  }) async {
    final query = <String, String>{
      'page': '$page',
      'per_page': '$perPage',
      if (search != null && search.isNotEmpty) 'search': search,
      'role': ?role,
    };

    final path = Uri(path: '/portal-users', queryParameters: query).toString();
    final response = await ApiClient.get(path);

    return PortalUserListPage.fromJson(
      response['data'] as Map<String, dynamic>,
    );
  }

  Future<PortalUser> createPortalUser({
    required String name,
    required String email,
    required String password,
    required String role,
    List<int> locationIds = const [],
  }) async {
    final response = await ApiClient.postJson(
      path: '/portal-users',
      body: {
        'name': name,
        'email': email,
        'password': password,
        'role': role,
        if (role == portalRoleLocationManager) 'location_ids': locationIds,
      },
    );

    return PortalUser.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<PortalUser> updatePortalUser({
    required int id,
    required String name,
    required String email,
    required String role,
    String? password,
    List<int> locationIds = const [],
  }) async {
    final response = await ApiClient.patchJson(
      path: '/portal-users/$id',
      body: {
        'name': name,
        'email': email,
        'role': role,
        if (password != null && password.isNotEmpty) 'password': password,
        if (role == portalRoleLocationManager) 'location_ids': locationIds,
      },
    );

    return PortalUser.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<PortalUser> changeStatus({
    required int id,
    required String status,
  }) async {
    final response = await ApiClient.patchJson(
      path: '/portal-users/$id/status',
      body: {'status': status},
    );

    return PortalUser.fromJson(response['data'] as Map<String, dynamic>);
  }
}
