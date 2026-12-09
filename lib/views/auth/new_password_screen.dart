import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import '../../utils/screen_size.dart';
import '../../utils/app_colors.dart';
import '../../utils/getx_registry.dart';
import '../../widgets/loading_widget.dart';
import '../../routes/app_routes.dart';

/// New Password Screen — enter OTP from email + new password
class NewPasswordScreen extends StatefulWidget {
  final String? token;

  const NewPasswordScreen({super.key, this.token});

  @override
  State<NewPasswordScreen> createState() => _NewPasswordScreenState();
}

class _NewPasswordScreenState extends State<NewPasswordScreen> {
  late final TextEditingController _otpController;
  late final TextEditingController _passwordController;
  late final TextEditingController _confirmController;

  @override
  void initState() {
    super.initState();
    final controller = GetXRegistry.auth();
    // Never lock the field — user types OTP from email.
    // Ignore auto-passed API token so field stays empty & editable.
    controller.resetToken.value = '';
    _otpController = TextEditingController();
    _passwordController = TextEditingController();
    _confirmController = TextEditingController();
  }

  @override
  void dispose() {
    _otpController.dispose();
    _passwordController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    ScreenSize.init(context);
    final controller = GetXRegistry.auth();

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        elevation: 0,
        leading: IconButton(
          icon: Icon(
            Icons.arrow_back,
            color: Colors.black,
            size: ScreenSize.isLargeTablet
                ? ScreenSize.textMedium * 2
                : (ScreenSize.isSmallTablet
                    ? ScreenSize.iconMedium
                    : ScreenSize.iconSmall),
          ),
          onPressed: () => Get.back(),
        ),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: EdgeInsets.all(ScreenSize.isLargeTablet
              ? ScreenSize.paddingMedium
              : (ScreenSize.isSmallTablet
                  ? ScreenSize.paddingExtraLarge
                  : ScreenSize.spacingSmall)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                  height: ScreenSize.isLargeTablet
                      ? ScreenSize.spacingHuge
                      : (ScreenSize.isSmallTablet
                          ? ScreenSize.spacingExtraLarge
                          : ScreenSize.spacingSmall)),
              Center(
                child: Image.asset(
                  'assets/images/fos_logo.jpg',
                  height: ScreenSize.isLargeTablet
                      ? 120
                      : (ScreenSize.isSmallTablet ? 100 : 80),
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) => Icon(
                    Icons.shopping_bag,
                    size: 60,
                    color: AppColors.primary,
                  ),
                ),
              ),
              SizedBox(
                  height: ScreenSize.isLargeTablet
                      ? ScreenSize.spacingLarge
                      : ScreenSize.spacingMedium),
              Text(
                'Reset Password',
                style: TextStyle(
                  fontSize: ScreenSize.isLargeTablet
                      ? ScreenSize.headingLarge * 1.4
                      : (ScreenSize.isSmallTablet
                          ? ScreenSize.headingLarge
                          : ScreenSize.headingMedium),
                  fontWeight: FontWeight.bold,
                  color: Colors.black,
                ),
                textAlign: TextAlign.center,
              ),
              SizedBox(
                  height: ScreenSize.isLargeTablet
                      ? ScreenSize.spacingLarge
                      : (ScreenSize.isSmallTablet
                          ? ScreenSize.spacingMedium
                          : ScreenSize.spacingSmall)),
              Text(
                'Enter the 6-digit OTP from your email and a new password',
                style: TextStyle(
                  fontSize: ScreenSize.isLargeTablet
                      ? ScreenSize.textExtraLarge * 2.2
                      : (ScreenSize.isSmallTablet
                          ? ScreenSize.textExtraLarge * 1.6
                          : ScreenSize.textLarge),
                  color: Colors.grey[600],
                ),
                textAlign: TextAlign.center,
              ),
              SizedBox(
                  height: ScreenSize.isLargeTablet
                      ? ScreenSize.spacingHuge
                      : (ScreenSize.isSmallTablet
                          ? ScreenSize.spacingExtraLarge
                          : ScreenSize.spacingSmall)),
              Obx(() => controller.resetGeneralError.value.isNotEmpty
                  ? Container(
                      padding: EdgeInsets.all(ScreenSize.spacingSmall),
                      margin: EdgeInsets.only(bottom: ScreenSize.spacingSmall),
                      decoration: BoxDecoration(
                        color: AppColors.errorLight,
                        borderRadius:
                            BorderRadius.circular(ScreenSize.inputBorderRadius),
                        border: Border.all(color: AppColors.error),
                      ),
                      child: Row(
                        children: [
                          Icon(Icons.error_outline,
                              color: AppColors.error,
                              size: ScreenSize.iconSmall),
                          SizedBox(width: ScreenSize.spacingSmall),
                          Expanded(
                            child: Text(
                              controller.resetGeneralError.value,
                              style: TextStyle(
                                color: AppColors.error,
                                fontSize: ScreenSize.textSmall,
                              ),
                            ),
                          ),
                        ],
                      ),
                    )
                  : const SizedBox.shrink()),

              // OTP — always editable, stable controller (no Obx wrap on field)
              Obx(() {
                final hasError = controller.resetTokenError.value.isNotEmpty;
                return TextField(
                  controller: _otpController,
                  keyboardType: TextInputType.number,
                  maxLength: 6,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  onChanged: (value) {
                    controller.resetToken.value = value;
                    controller.resetTokenError.value = '';
                    controller.resetGeneralError.value = '';
                  },
                  style: TextStyle(fontSize: ScreenSize.textMedium),
                  decoration: InputDecoration(
                    labelText: 'OTP',
                    counterText: '',
                    labelStyle: TextStyle(
                      fontSize: ScreenSize.textMedium,
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    floatingLabelStyle: TextStyle(
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    hintText: '6-digit OTP from email',
                    hintStyle: TextStyle(fontSize: ScreenSize.textMedium),
                    prefixIcon: Icon(Icons.pin_outlined,
                        color: Colors.grey[600], size: ScreenSize.iconMedium),
                    border: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: const BorderSide(
                          color: Color(0xFF0B5306), width: 2),
                    ),
                  ),
                );
              }),
              Obx(() => controller.resetTokenError.value.isNotEmpty
                  ? Padding(
                      padding: EdgeInsets.only(
                          top: ScreenSize.spacingExtraSmall,
                          left: ScreenSize.spacingSmall),
                      child: Text(
                        controller.resetTokenError.value,
                        style: TextStyle(
                          color: AppColors.error,
                          fontSize: ScreenSize.textSmall,
                        ),
                      ),
                    )
                  : SizedBox(height: ScreenSize.spacingSmall)),

              Obx(() {
                final hasError =
                    controller.resetPasswordError.value.isNotEmpty;
                return TextField(
                  controller: _passwordController,
                  obscureText: !controller.isPasswordVisible.value,
                  onChanged: (value) {
                    controller.newPassword.value = value;
                    controller.resetPasswordError.value = '';
                    controller.resetGeneralError.value = '';
                  },
                  style: TextStyle(fontSize: ScreenSize.textMedium),
                  decoration: InputDecoration(
                    labelText: 'New Password',
                    labelStyle: TextStyle(
                      fontSize: ScreenSize.textMedium,
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    floatingLabelStyle: TextStyle(
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    hintText: 'Enter new password',
                    prefixIcon: Icon(Icons.lock_outlined,
                        color: Colors.grey[600], size: ScreenSize.iconMedium),
                    suffixIcon: IconButton(
                      icon: Icon(
                        controller.isPasswordVisible.value
                            ? Icons.visibility_outlined
                            : Icons.visibility_off_outlined,
                        color: Colors.grey[600],
                        size: ScreenSize.iconSmall,
                      ),
                      onPressed: () {
                        controller.isPasswordVisible.value =
                            !controller.isPasswordVisible.value;
                      },
                    ),
                    border: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: const BorderSide(
                          color: Color(0xFF0B5306), width: 2),
                    ),
                  ),
                );
              }),
              Obx(() => controller.resetPasswordError.value.isNotEmpty
                  ? Padding(
                      padding: EdgeInsets.only(
                          top: ScreenSize.spacingExtraSmall,
                          left: ScreenSize.spacingSmall),
                      child: Text(
                        controller.resetPasswordError.value,
                        style: TextStyle(
                          color: AppColors.error,
                          fontSize: ScreenSize.textSmall,
                        ),
                      ),
                    )
                  : SizedBox(height: ScreenSize.spacingSmall)),

              Obx(() {
                final hasError =
                    controller.resetConfirmPasswordError.value.isNotEmpty;
                return TextField(
                  controller: _confirmController,
                  obscureText: !controller.isPasswordVisible.value,
                  onChanged: (value) {
                    controller.resetConfirmPassword.value = value;
                    controller.resetConfirmPasswordError.value = '';
                    controller.resetGeneralError.value = '';
                  },
                  style: TextStyle(fontSize: ScreenSize.textMedium),
                  decoration: InputDecoration(
                    labelText: 'Confirm Password',
                    labelStyle: TextStyle(
                      fontSize: ScreenSize.textMedium,
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    floatingLabelStyle: TextStyle(
                      color: hasError ? Colors.red : const Color(0xFF0B5306),
                    ),
                    hintText: 'Confirm new password',
                    prefixIcon: Icon(Icons.lock_outlined,
                        color: Colors.grey[600], size: ScreenSize.iconMedium),
                    border: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    enabledBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: BorderSide(color: Colors.grey[300]!),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius:
                          BorderRadius.circular(ScreenSize.inputBorderRadius),
                      borderSide: const BorderSide(
                          color: Color(0xFF0B5306), width: 2),
                    ),
                  ),
                );
              }),
              Obx(() => controller.resetConfirmPasswordError.value.isNotEmpty
                  ? Padding(
                      padding: EdgeInsets.only(
                          top: ScreenSize.spacingExtraSmall,
                          left: ScreenSize.spacingSmall),
                      child: Text(
                        controller.resetConfirmPasswordError.value,
                        style: TextStyle(
                          color: AppColors.error,
                          fontSize: ScreenSize.textSmall,
                        ),
                      ),
                    )
                  : SizedBox(height: ScreenSize.spacingSmall)),

              Obx(() => SizedBox(
                    width: double.infinity,
                    height: ScreenSize.buttonHeightMedium,
                    child: ElevatedButton(
                      onPressed: controller.isResetPasswordLoading.value
                          ? null
                          : () {
                              controller.resetToken.value =
                                  _otpController.text.trim();
                              controller.newPassword.value =
                                  _passwordController.text;
                              controller.resetConfirmPassword.value =
                                  _confirmController.text;
                              controller.resetPassword();
                            },
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF0B5306),
                        foregroundColor: Colors.white,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(
                              ScreenSize.buttonBorderRadius),
                        ),
                        elevation: 0,
                      ),
                      child: ButtonLoading(
                        isLoading: controller.isResetPasswordLoading.value,
                        child: Text(
                          'Reset Password',
                          style: TextStyle(
                            fontSize: ScreenSize.textMedium,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ),
                  )),
              SizedBox(height: ScreenSize.spacingMedium),
              TextButton(
                onPressed: () => Get.offNamed(AppRoutes.login),
                child: Text(
                  'Back to Login',
                  style: TextStyle(
                    color: const Color(0xFF0B5306),
                    fontSize: ScreenSize.textMedium,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
