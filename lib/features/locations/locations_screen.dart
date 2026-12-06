import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import '../../core/constants/app_radius.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/navigation_utils.dart';
import '../../core/utils/responsive_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import 'create_edit_location_screen.dart';
import 'data/location_api_service.dart';
import 'data/location_model.dart';

class LocationsScreen extends StatefulWidget {
  const LocationsScreen({super.key});

  @override
  State<LocationsScreen> createState() => _LocationsScreenState();
}

class _LocationsScreenState extends State<LocationsScreen> {
  final _locationApiService = const LocationApiService();
  final _searchController = TextEditingController();

  List<Location> _locations = [];
  bool _isLoading = true;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });

    try {
      final locations = await _locationApiService.getLocations();
      if (!mounted) return;
      setState(() {
        _locations = locations;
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
        _loadError = 'Could not load locations. Please try again.';
      });
    }
  }

  List<Location> get _visibleLocations {
    final query = _searchController.text.trim().toLowerCase();
    if (query.isEmpty) return _locations;

    return _locations
        .where((location) => location.name.toLowerCase().contains(query))
        .toList();
  }

  Future<void> _goToCreateLocation() async {
    final created = await NavigationUtils.push<bool>(
      const CreateEditLocationScreen(),
      context: context,
    );
    if (created == true) _load();
  }

  Future<void> _goToEditLocation(Location location) async {
    final updated = await NavigationUtils.push<bool>(
      CreateEditLocationScreen(location: location),
      context: context,
    );
    if (updated == true) _load();
  }

  Future<void> _toggleStatus(Location location) async {
    try {
      await _locationApiService.changeLocationStatus(
        locationId: location.id,
        status: location.isActive ? 'inactive' : 'active',
      );
      _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      SnackbarUtils.showError(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Locations')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding:
              ResponsiveUtils.screenPadding(context) +
              const EdgeInsets.symmetric(vertical: AppSpacing.md),
          children: [
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _searchController,
                    onChanged: (_) => setState(() {}),
                    autocorrect: false,
                    decoration: const InputDecoration(
                      hintText: 'Search locations by name...',
                      prefixIcon: Icon(Icons.search),
                    ),
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                ElevatedButton.icon(
                  onPressed: _goToCreateLocation,
                  icon: const Icon(Icons.add, size: 18),
                  label: const Text('Add Location'),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.lg),
            _buildBody(context),
          ],
        ),
      ),
    );
  }

  Widget _buildBody(BuildContext context) {
    if (_isLoading && _locations.isEmpty) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpacing.xl * 2),
        child: Center(child: CircularProgressIndicator()),
      );
    }

    if (_loadError != null && _locations.isEmpty) {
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

    final visible = _visibleLocations;

    if (visible.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
        child: Column(
          children: [
            const Icon(
              Icons.storefront_outlined,
              size: 48,
              color: AppColors.textMuted,
            ),
            const SizedBox(height: AppSpacing.md),
            Text(
              _locations.isEmpty ? 'No locations yet' : 'No matching locations',
              style: AppTypography.headlineSm(color: AppColors.textPrimary),
            ),
            const SizedBox(height: AppSpacing.xs),
            Text(
              _locations.isEmpty
                  ? 'Add your first location to start assigning staff and kiosk devices to it.'
                  : 'Try a different search term.',
              textAlign: TextAlign.center,
              style: AppTypography.bodyMd(color: AppColors.textSecondary),
            ),
            if (_locations.isEmpty) ...[
              const SizedBox(height: AppSpacing.lg),
              ElevatedButton.icon(
                onPressed: _goToCreateLocation,
                icon: const Icon(Icons.add),
                label: const Text('Add Location'),
              ),
            ],
          ],
        ),
      );
    }

    return Column(
      children: [
        for (final location in visible)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: _LocationCard(
              location: location,
              onEdit: () => _goToEditLocation(location),
              onToggleStatus: () => _toggleStatus(location),
            ),
          ),
      ],
    );
  }
}

class _LocationCard extends StatelessWidget {
  const _LocationCard({
    required this.location,
    required this.onEdit,
    required this.onToggleStatus,
  });

  final Location location;
  final VoidCallback onEdit;
  final VoidCallback onToggleStatus;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surfaceCard,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      location.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: AppTypography.titleMd(color: AppColors.textPrimary),
                    ),
                    if (location.addressLabel != null) ...[
                      const SizedBox(height: AppSpacing.xs),
                      Text(
                        location.addressLabel!,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: AppTypography.bodyMd(color: AppColors.textMuted),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              _statusChip(location.isActive),
              const SizedBox(width: AppSpacing.xs),
              PopupMenuButton<String>(
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(AppRadius.base),
                ),
                onSelected: (value) {
                  if (value == 'toggle') onToggleStatus();
                },
                itemBuilder: (context) => [
                  PopupMenuItem(
                    value: 'toggle',
                    child: Text(location.isActive ? 'Deactivate' : 'Activate'),
                  ),
                ],
                child: const Icon(
                  Icons.more_vert,
                  color: AppColors.textMuted,
                  size: 20,
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          Container(
            padding: const EdgeInsets.all(AppSpacing.sm),
            decoration: BoxDecoration(
              color: AppColors.surfaceInput,
              borderRadius: BorderRadius.circular(AppRadius.base),
            ),
            child: Row(
              children: [
                const Icon(
                  Icons.groups_outlined,
                  size: 18,
                  color: AppColors.textSecondary,
                ),
                const SizedBox(width: AppSpacing.sm),
                Text(
                  '${location.staffCount ?? 0} Staff Assigned',
                  style: AppTypography.labelLg(color: AppColors.textPrimary),
                ),
              ],
            ),
          ),
          const SizedBox(height: AppSpacing.md),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton.icon(
              onPressed: onEdit,
              icon: const Icon(Icons.edit_outlined, size: 16),
              label: const Text('Edit Location'),
            ),
          ),
        ],
      ),
    );
  }

  Widget _statusChip(bool isActive) {
    final background = isActive
        ? AppColors.onDutyBackground
        : AppColors.offDutyBackground;
    final border = isActive ? AppColors.onDutyBorder : AppColors.offDutyBorder;
    final text = isActive ? AppColors.onDutyText : AppColors.offDutyText;
    final dot = isActive ? AppColors.onDutyDot : AppColors.offDutyDot;

    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: 4,
      ),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.full),
        border: Border.all(color: border),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
          ),
          const SizedBox(width: AppSpacing.xs),
          Text(
            isActive ? 'Active' : 'Inactive',
            style: AppTypography.labelSm(color: text),
          ),
        ],
      ),
    );
  }
}
