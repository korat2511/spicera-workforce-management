import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../network/api_client.dart';

class KioskDeviceController extends ValueNotifier<String?> {
  KioskDeviceController() : super(null);

  static const String _prefsKey = 'kiosk_device_token';
  static const String _deviceIdPrefsKey = 'kiosk_device_id';
  static const String _locationIdPrefsKey = 'kiosk_device_location_id';
  static const String _locationNamePrefsKey = 'kiosk_device_location_name';

  bool get isPaired => value != null;
  int? pairedDeviceId;
  int? pairedLocationId;
  String? pairedLocationName;

  Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString(_prefsKey);
    ApiClient.setKioskToken(token);
    pairedDeviceId = prefs.getInt(_deviceIdPrefsKey);
    pairedLocationId = prefs.getInt(_locationIdPrefsKey);
    pairedLocationName = prefs.getString(_locationNamePrefsKey);
    value = token;
  }

  Future<void> pair({
    required int deviceId,
    required String token,
    int? locationId,
    String? locationName,
  }) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_prefsKey, token);
    await prefs.setInt(_deviceIdPrefsKey, deviceId);
    if (locationId != null) {
      await prefs.setInt(_locationIdPrefsKey, locationId);
    }
    if (locationName != null) {
      await prefs.setString(_locationNamePrefsKey, locationName);
    }
    ApiClient.setKioskToken(token);
    pairedDeviceId = deviceId;
    pairedLocationId = locationId;
    pairedLocationName = locationName;
    value = token;
  }

  Future<void> unpair() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_prefsKey);
    await prefs.remove(_deviceIdPrefsKey);
    await prefs.remove(_locationIdPrefsKey);
    await prefs.remove(_locationNamePrefsKey);
    ApiClient.setKioskToken(null);
    pairedDeviceId = null;
    pairedLocationId = null;
    pairedLocationName = null;
    value = null;
  }
}

final kioskDeviceController = KioskDeviceController();
