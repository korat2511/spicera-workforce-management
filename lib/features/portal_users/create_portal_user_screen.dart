import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/navigation_utils.dart';
import '../../core/utils/responsive_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import '../../shared_widgets/app_section_card.dart';
import '../../shared_widgets/app_segmented_control.dart';
import '../locations/data/location_api_service.dart';
import '../locations/data/location_model.dart';
import 'data/portal_user_api_service.dart';
import 'data/portal_user_model.dart';

/// Lets the owner grant a Shop Admin or Location Manager access to the
/// browser-based team portal. The password is set directly here (shown
/// once) rather than emailed — there's no invite-by-email flow yet.
class CreatePortalUserScreen extends StatefulWidget {
  const CreatePortalUserScreen({super.key});

  @override
  State<CreatePortalUserScreen> createState() => _CreatePortalUserScreenState();
}

class _CreatePortalUserScreenState extends State<CreatePortalUserScreen> {
  static const _roleLabels = ['Shop Admin', 'Location Manager'];

  final _formKey = GlobalKey<FormState>();
  final _portalUserApiService = const PortalUserApiService();
  final _locationApiService = const LocationApiService();

  final _nameController = TextEditingController();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();

  String _role = portalRoleShopAdmin;
  bool _obscurePassword = true;
  bool _isSaving = false;

  List<Location> _locations = [];
  bool _isLoadingLocations = true;
  final Set<int> _locationIds = {};

  @override
  void initState() {
    super.initState();
    _loadLocations();
  }

  Future<void> _loadLocations() async {
    try {
      final locations = await _locationApiService.getLocations(
        status: 'active',
      );
      if (!mounted) return;
      setState(() {
        _locations = locations;
        _isLoadingLocations = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _isLoadingLocations = false);
      SnackbarUtils.showError(context, e.message);
    }
  }

  @override
  void dispose() {
    _nameController.dispose();
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  String get _roleLabel =>
      _role == portalRoleShopAdmin ? 'Shop Admin' : 'Location Manager';

  void _onRoleLabelChanged(String label) {
    setState(
      () => _role = label == 'Shop Admin'
          ? portalRoleShopAdmin
          : portalRoleLocationManager,
    );
  }

  Future<void> _handleSave() async {
    FocusManager.instance.primaryFocus?.unfocus();
    if (!_formKey.currentState!.validate()) return;
    if (_role == portalRoleLocationManager && _locationIds.isEmpty) {
      SnackbarUtils.showError(
        context,
        'Select at least one location for a Location Manager.',
      );
      return;
    }

    setState(() => _isSaving = true);
    try {
      await _portalUserApiService.createPortalUser(
        name: _nameController.text.trim(),
        email: _emailController.text.trim(),
        password: _passwordController.text,
        role: _role,
        locationIds: _locationIds.toList(),
      );
      if (!mounted) return;
      NavigationUtils.pop(true, context);
    } on ApiValidationException catch (e) {
      if (!mounted) return;
      setState(() => _isSaving = false);
      SnackbarUtils.showError(context, e.firstMessage);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _isSaving = false);
      SnackbarUtils.showError(context, e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _isSaving = false);
      SnackbarUtils.showError(
        context,
        'Something went wrong. Please try again.',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(title: const Text('Add Team Member')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding:
              ResponsiveUtils.screenPadding(context) +
              const EdgeInsets.symmetric(vertical: AppSpacing.lg),
          children: [
            AppSectionCard(
              letter: 'A',
              title: 'Access Details',
              subtitle: 'Who they are and how they log in',
              children: [
                _labeledField(
                  label: 'Full Name',
                  required: true,
                  field: TextFormField(
                    controller: _nameController,
                    textCapitalization: TextCapitalization.words,
                    autocorrect: false,
                    validator: (value) =>
                        (value == null || value.trim().isEmpty)
                        ? 'Enter a name'
                        : null,
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                _labeledField(
                  label: 'Email',
                  required: true,
                  helper: 'They\'ll use this to log into the team portal',
                  field: TextFormField(
                    controller: _emailController,
                    keyboardType: TextInputType.emailAddress,
                    autocorrect: false,
                    validator: (value) {
                      if (value == null || value.trim().isEmpty) {
                        return 'Enter an email address';
                      }
                      if (!value.contains('@')) return 'Enter a valid email';
                      return null;
                    },
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                _labeledField(
                  label: 'Password',
                  required: true,
                  helper:
                      'Share this with them directly — it isn\'t emailed automatically',
                  field: TextFormField(
                    controller: _passwordController,
                    obscureText: _obscurePassword,
                    autocorrect: false,
                    decoration: InputDecoration(
                      suffixIcon: IconButton(
                        icon: Icon(
                          _obscurePassword
                              ? Icons.visibility_outlined
                              : Icons.visibility_off_outlined,
                        ),
                        onPressed: () => setState(
                          () => _obscurePassword = !_obscurePassword,
                        ),
                      ),
                    ),
                    validator: (value) => (value == null || value.length < 8)
                        ? 'At least 8 characters'
                        : null,
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xl),
            AppSectionCard(
              letter: 'B',
              title: 'Role & Access',
              subtitle: 'What they can see and do',
              children: [
                _labeledField(
                  label: 'Role',
                  required: true,
                  field: AppSegmentedControl(
                    options: _roleLabels,
                    value: _roleLabel,
                    onChanged: _onRoleLabelChanged,
                  ),
                ),
                if (_role == portalRoleLocationManager) ...[
                  const SizedBox(height: AppSpacing.lg),
                  _labeledField(
                    label: 'Locations',
                    required: true,
                    helper:
                        'They\'ll only see attendance, payroll, and '
                        'reports for the location(s) selected here',
                    field: _isLoadingLocations
                        ? const Padding(
                            padding: EdgeInsets.symmetric(
                              vertical: AppSpacing.sm,
                            ),
                            child: LinearProgressIndicator(),
                          )
                        : _locations.isEmpty
                        ? Text(
                            'No locations available. Add one from More > Locations.',
                            style: AppTypography.bodyMd(color: AppColors.error),
                          )
                        : Wrap(
                            spacing: AppSpacing.sm,
                            runSpacing: AppSpacing.sm,
                            children: [
                              for (final location in _locations)
                                FilterChip(
                                  label: Text(location.name),
                                  selected: _locationIds.contains(location.id),
                                  onSelected: (selected) => setState(() {
                                    if (selected) {
                                      _locationIds.add(location.id);
                                    } else {
                                      _locationIds.remove(location.id);
                                    }
                                  }),
                                ),
                            ],
                          ),
                  ),
                ],
              ],
            ),
          ],
        ),
      ),
      bottomNavigationBar: _buildFooter(context),
    );
  }

  Widget _buildFooter(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.end,
          children: [
            OutlinedButton(
              onPressed: _isSaving
                  ? null
                  : () {
                      FocusManager.instance.primaryFocus?.unfocus();
                      NavigationUtils.pop(null, context);
                    },
              child: const Text('Cancel'),
            ),
            const SizedBox(width: AppSpacing.sm),
            ElevatedButton(
              onPressed: _isSaving ? null : _handleSave,
              child: _isSaving
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        valueColor: AlwaysStoppedAnimation(AppColors.onPrimary),
                      ),
                    )
                  : const Text('Save'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _labeledField({
    required String label,
    bool required = false,
    String? helper,
    required Widget field,
  }) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        RichText(
          text: TextSpan(
            style: AppTypography.labelLg(
              color: AppColors.textPrimary,
            ).copyWith(fontSize: 15),
            children: [
              TextSpan(text: label),
              if (required)
                TextSpan(
                  text: ' *',
                  style: AppTypography.labelLg(
                    color: AppColors.error,
                  ).copyWith(fontSize: 15),
                ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        field,
        if (helper != null) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(helper, style: AppTypography.bodyMd(color: AppColors.textMuted)),
        ],
      ],
    );
  }
}
