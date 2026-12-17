import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import '../../core/constants/app_radius.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/navigation_utils.dart';
import '../../core/utils/responsive_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import 'create_portal_user_screen.dart';
import 'data/portal_user_api_service.dart';
import 'data/portal_user_model.dart';

/// Lets the owner manage who has browser-based "team portal" access (Shop
/// Admins and Location Managers) — see CreatePortalUserScreen for what each
/// role can do.
class PortalUsersScreen extends StatefulWidget {
  const PortalUsersScreen({super.key});

  @override
  State<PortalUsersScreen> createState() => _PortalUsersScreenState();
}

class _PortalUsersScreenState extends State<PortalUsersScreen> {
  final _portalUserApiService = const PortalUserApiService();
  final _searchController = TextEditingController();
  Timer? _debounce;

  List<PortalUser> _items = [];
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
    _debounce?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _loadError = null;
    });
    try {
      final page = await _portalUserApiService.getPortalUsers(
        search: _searchController.text.trim(),
      );
      if (!mounted) return;
      setState(() {
        _items = page.items;
        _isLoading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _isLoading = false;
        _loadError = e.message;
      });
    }
  }

  void _onSearchChanged(String _) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), _load);
  }

  Future<void> _toggleStatus(PortalUser user) async {
    try {
      await _portalUserApiService.changeStatus(
        id: user.id,
        status: user.isActive ? 'inactive' : 'active',
      );
      if (!mounted) return;
      _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      SnackbarUtils.showError(context, e.message);
    }
  }

  Future<void> _addPortalUser() async {
    final created = await NavigationUtils.push<bool>(
      const CreatePortalUserScreen(),
      context: context,
    );
    if (created == true && mounted) {
      SnackbarUtils.showSuccess(context, 'Team member added.');
      _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: const Text('Team Access'),
        actions: [
          IconButton(
            onPressed: _addPortalUser,
            icon: const Icon(Icons.person_add_alt_1_outlined),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding:
              ResponsiveUtils.screenPadding(context) +
              const EdgeInsets.symmetric(vertical: AppSpacing.md),
          children: [
            TextField(
              controller: _searchController,
              onChanged: _onSearchChanged,
              decoration: const InputDecoration(
                hintText: 'Search by name or email...',
                prefixIcon: Icon(Icons.search),
              ),
            ),
            const SizedBox(height: AppSpacing.lg),
            if (_isLoading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: AppSpacing.xl),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_loadError != null)
              Column(
                children: [
                  Text(
                    _loadError!,
                    textAlign: TextAlign.center,
                    style: AppTypography.bodyLg(color: AppColors.error),
                  ),
                  const SizedBox(height: AppSpacing.sm),
                  TextButton(onPressed: _load, child: const Text('Retry')),
                ],
              )
            else if (_items.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
                child: Column(
                  children: [
                    const Icon(
                      Icons.group_outlined,
                      size: 48,
                      color: AppColors.textMuted,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      'No team members yet',
                      style: AppTypography.headlineSm(
                        color: AppColors.textPrimary,
                      ),
                    ),
                  ],
                ),
              )
            else
              for (final user in _items) ...[
                _PortalUserCard(user: user, onToggleStatus: _toggleStatus),
                const SizedBox(height: AppSpacing.md),
              ],
          ],
        ),
      ),
    );
  }
}

class _PortalUserCard extends StatelessWidget {
  const _PortalUserCard({required this.user, required this.onToggleStatus});

  final PortalUser user;
  final Future<void> Function(PortalUser user) onToggleStatus;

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
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      user.name,
                      style: AppTypography.titleMd(
                        color: AppColors.textPrimary,
                      ),
                    ),
                    Text(
                      user.email,
                      style: AppTypography.bodyMd(color: AppColors.textMuted),
                    ),
                  ],
                ),
              ),
              if (user.isOwner)
                Text(
                  'You',
                  style: AppTypography.labelSm(color: AppColors.textMuted),
                )
              else
                Switch(
                  value: user.isActive,
                  onChanged: (_) => onToggleStatus(user),
                ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.xs,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppSpacing.sm,
                  vertical: 2,
                ),
                decoration: BoxDecoration(
                  color: AppColors.surfaceHighlight,
                  borderRadius: BorderRadius.circular(AppRadius.full),
                ),
                child: Text(
                  user.roleLabel,
                  style: AppTypography.labelSm(color: AppColors.primary),
                ),
              ),
              if (user.isLocationManager && user.locations.isNotEmpty)
                Text(
                  user.locationNames,
                  style: AppTypography.bodySm(color: AppColors.textMuted),
                ),
            ],
          ),
        ],
      ),
    );
  }
}
