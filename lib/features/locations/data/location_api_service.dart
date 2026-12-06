import '../../../core/network/api_client.dart';
import 'location_model.dart';

class LocationApiService {
  const LocationApiService();

  Future<List<Location>> getLocations({String? search, String? status}) async {
    final query = <String, String>{
      if (search != null && search.isNotEmpty) 'search': search,
      if (status != null && status.isNotEmpty) 'status': status,
    };

    final path = Uri(path: '/locations', queryParameters: query).toString();
    final response = await ApiClient.get(path);
    final data = response['data'] as List;

    return data
        .map((json) => Location.fromJson(json as Map<String, dynamic>))
        .toList();
  }

  Future<Location> createLocation({
    required String name,
    String? streetAddress,
    String? suburb,
    String? state,
    String? postcode,
  }) async {
    final response = await ApiClient.postJson(
      path: '/locations',
      body: {
        'name': name,
        'street_address': streetAddress,
        'suburb': suburb,
        'state': state,
        'postcode': postcode,
      },
    );

    return Location.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<Location> updateLocation({
    required int locationId,
    required String name,
    String? streetAddress,
    String? suburb,
    String? state,
    String? postcode,
  }) async {
    final response = await ApiClient.patchJson(
      path: '/locations/$locationId',
      body: {
        'name': name,
        'street_address': streetAddress,
        'suburb': suburb,
        'state': state,
        'postcode': postcode,
      },
    );

    return Location.fromJson(response['data'] as Map<String, dynamic>);
  }

  Future<Location> changeLocationStatus({
    required int locationId,
    required String status,
  }) async {
    final response = await ApiClient.patchJson(
      path: '/locations/$locationId/status',
      body: {'status': status},
    );

    return Location.fromJson(response['data'] as Map<String, dynamic>);
  }
}
