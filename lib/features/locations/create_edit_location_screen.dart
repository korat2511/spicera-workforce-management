import 'package:flutter/material.dart';

import '../../core/constants/app_colors.dart';
import '../../core/constants/app_spacing.dart';
import '../../core/constants/app_typography.dart';
import '../../core/network/api_exception.dart';
import '../../core/utils/navigation_utils.dart';
import '../../core/utils/responsive_utils.dart';
import '../../core/utils/snackbar_utils.dart';
import '../../shared_widgets/app_section_card.dart';
import 'data/location_api_service.dart';
import 'data/location_model.dart';

class CreateEditLocationScreen extends StatefulWidget {
  const CreateEditLocationScreen({super.key, this.location});

  final Location? location;

  bool get isEditing => location != null;

  @override
  State<CreateEditLocationScreen> createState() =>
      _CreateEditLocationScreenState();
}

class _CreateEditLocationScreenState extends State<CreateEditLocationScreen> {
  static const _states = ['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

  final _formKey = GlobalKey<FormState>();
  final _locationApiService = const LocationApiService();

  late final _nameController = TextEditingController(
    text: widget.location?.name ?? '',
  );
  late final _streetAddressController = TextEditingController(
    text: widget.location?.streetAddress ?? '',
  );
  late final _suburbController = TextEditingController(
    text: widget.location?.suburb ?? '',
  );
  late final _postcodeController = TextEditingController(
    text: widget.location?.postcode ?? '',
  );

  String? _state;
  bool _isSaving = false;

  @override
  void initState() {
    super.initState();
    _state = widget.location?.state;
  }

  @override
  void dispose() {
    _nameController.dispose();
    _streetAddressController.dispose();
    _suburbController.dispose();
    _postcodeController.dispose();
    super.dispose();
  }

  String? _validateName(String? value) {
    if (value == null || value.trim().isEmpty) {
      return 'Location name is required';
    }
    return null;
  }

  Future<void> _handleSave() async {
    FocusManager.instance.primaryFocus?.unfocus();

    if (!_formKey.currentState!.validate()) return;

    setState(() => _isSaving = true);

    try {
      if (widget.isEditing) {
        await _locationApiService.updateLocation(
          locationId: widget.location!.id,
          name: _nameController.text.trim(),
          streetAddress: _streetAddressController.text.trim(),
          suburb: _suburbController.text.trim(),
          state: _state,
          postcode: _postcodeController.text.trim(),
        );
      } else {
        await _locationApiService.createLocation(
          name: _nameController.text.trim(),
          streetAddress: _streetAddressController.text.trim(),
          suburb: _suburbController.text.trim(),
          state: _state,
          postcode: _postcodeController.text.trim(),
        );
      }

      if (!mounted) return;
      setState(() => _isSaving = false);
      SnackbarUtils.showSuccess(
        context,
        widget.isEditing ? 'Location updated' : 'Location added',
      );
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
      appBar: AppBar(
        title: Text(widget.isEditing ? 'Edit Location' : 'Add Location'),
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding:
              ResponsiveUtils.screenPadding(context) +
              const EdgeInsets.symmetric(vertical: AppSpacing.lg),
          children: [
            AppSectionCard(
              letter: 'A',
              title: 'Location Details',
              subtitle: 'Name & address',
              children: [
                _labeledField(
                  label: 'Location Name',
                  required: true,
                  field: TextFormField(
                    controller: _nameController,
                    textCapitalization: TextCapitalization.words,
                    autocorrect: false,
                    validator: _validateName,
                    decoration: const InputDecoration(
                      hintText: 'e.g. Little Birria – Gladesville',
                    ),
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                _labeledField(
                  label: 'Street Address',
                  field: TextFormField(
                    controller: _streetAddressController,
                    autocorrect: false,
                  ),
                ),
                const SizedBox(height: AppSpacing.lg),
                _fieldRow(context, [
                  _labeledField(
                    label: 'Suburb',
                    field: TextFormField(
                      controller: _suburbController,
                      autocorrect: false,
                    ),
                  ),
                  _labeledField(
                    label: 'State',
                    field: DropdownButtonFormField<String>(
                      initialValue: _state,
                      hint: const Text('Select'),
                      items: [
                        for (final s in _states)
                          DropdownMenuItem(value: s, child: Text(s)),
                      ],
                      onChanged: (v) => setState(() => _state = v),
                    ),
                  ),
                  _labeledField(
                    label: 'Postcode',
                    field: TextFormField(
                      controller: _postcodeController,
                      keyboardType: TextInputType.number,
                      autocorrect: false,
                    ),
                  ),
                ]),
              ],
            ),
          ],
        ),
      ),
      bottomNavigationBar: _buildFooter(context),
    );
  }

  Widget _buildFooter(BuildContext context) {
    return Container(
      padding:
          ResponsiveUtils.screenPadding(context) +
          const EdgeInsets.symmetric(vertical: AppSpacing.md),
      decoration: const BoxDecoration(
        color: AppColors.surfaceCard,
        border: Border(top: BorderSide(color: AppColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            Expanded(
              child: Text(
                'Fields marked * are required.',
                style: AppTypography.bodyMd(color: AppColors.textMuted),
              ),
            ),
            const SizedBox(width: AppSpacing.md),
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
                  : Text(widget.isEditing ? 'Save Changes' : 'Add Location'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _labeledField({
    required String label,
    bool required = false,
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
      ],
    );
  }

  Widget _fieldRow(BuildContext context, List<Widget> children) {
    if (ResponsiveUtils.isMobile(context)) {
      return Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            children[i],
            if (i != children.length - 1) const SizedBox(height: AppSpacing.md),
          ],
        ],
      );
    }
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var i = 0; i < children.length; i++) ...[
          Expanded(child: children[i]),
          if (i != children.length - 1) const SizedBox(width: AppSpacing.md),
        ],
      ],
    );
  }
}
