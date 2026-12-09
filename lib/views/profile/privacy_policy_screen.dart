import 'package:flutter/material.dart';
import '../../utils/screen_size.dart';
import '../../utils/app_colors.dart';

/// Privacy Policy Screen
class PrivacyPolicyScreen extends StatelessWidget {
  const PrivacyPolicyScreen({super.key});

  @override
  Widget build(BuildContext context) {
    ScreenSize.init(context);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Privacy Policy',
          style: TextStyle(fontSize: ScreenSize.headingMedium),
        ),
        backgroundColor: AppColors.primary,
        foregroundColor: AppColors.textWhite,
        elevation: 0,
        centerTitle: true,
        toolbarHeight: ScreenSize.buttonHeightLarge,
      ),
      body: SingleChildScrollView(
        padding: EdgeInsets.all(ScreenSize.spacingLarge),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Privacy Policy',
              style: TextStyle(
                fontSize: ScreenSize.headingLarge,
                fontWeight: FontWeight.bold,
                color: AppColors.textPrimary,
              ),
            ),
            SizedBox(height: ScreenSize.spacingSmall),
            Text(
              'Last Updated: October 27, 2026',
              style: TextStyle(
                fontSize: ScreenSize.textSmall,
                color: AppColors.textSecondary,
              ),
            ),
            SizedBox(height: ScreenSize.spacingExtraLarge),
            _buildSection(
              title: '1. Introduction',
              content:
                  'We respect your privacy and are committed to protecting your personal data. This privacy policy explains how we collect, use, and safeguard your information when you use our e-commerce application.',
            ),
            _buildSection(
              title: '2. Information We Handle',
              content:
                  'Depending on the features you use, we may handle:\n\n• Account details such as your name, email address, phone number, sign-in details, and profile information\n• Order and delivery details, including products purchased, order and payment status, delivery address, and support or return requests\n• Payment transaction details needed to confirm and manage an order. Payment providers such as Stripe handle payment credentials under their own privacy policies\n• Customer-support messages, product reviews, ratings, and reports about reviews\n• Device location, if you grant permission and request address detection\n• A device notification token and basic device/app details when you enable push notifications\n• Technical information sent during app or website requests, such as device/app version and diagnostic or security logs where generated',
            ),
            _buildSection(
              title: '3. How We Use Information',
              content:
                  'We use information as needed to create and manage your account; provide app features; process purchases, payments, delivery, returns, and order support; respond to questions; display and moderate product reviews and investigate reports; send order, account, and service notifications subject to your settings; protect the app; troubleshoot issues; and meet legal obligations.',
            ),
            _buildSection(
              title: '4. Information Sharing',
              content:
                  'We do not sell your personal information. We may share information as reasonably needed with service providers that help operate the app and fulfil orders, such as payment processors, hosting providers, delivery partners, and notification or customer-support providers. We may also disclose information where required by law, to protect users or our rights, or as part of a business transfer. Third-party providers may process information under their own privacy policies.',
            ),
            _buildSection(
              title: '5. Location and Device Permissions',
              content:
                  'Location access is used only when you request address detection and grant the relevant device permission. You can manage or revoke permissions in your device settings. If you deny location access, you may need to enter your delivery address manually. Push notifications can be managed in the app or device settings.',
            ),
            _buildSection(
              title: '6. Data Retention and Security',
              content:
                  'We keep information for as long as reasonably necessary to provide the service, manage your account and orders, resolve disputes, protect the service, and meet applicable legal or accounting requirements. Retention periods may differ by data type and legal requirements. We use safeguards intended to protect information, but no method of internet transmission or electronic storage is completely secure.',
            ),
            _buildSection(
              title: '7. Your Choices and Account Deletion',
              content:
                  'You can update certain account details in the app, manage device permissions and notification settings, and request account deletion using the account-deletion option in the app. Some information may need to be retained where required by law or for legitimate order, security, or dispute-resolution purposes. Depending on where you live, you may have rights to access, correct, delete, restrict, or object to certain processing. Contact us to make a request; we may need to verify your identity before responding.',
            ),
            _buildSection(
              title: '8. Children',
              content:
                  'Our shopping services are not intended for children who are not permitted to use them under the laws that apply where they live. We do not knowingly seek to collect personal information from children. If you believe a child has provided us with personal information, please contact us.',
            ),
            _buildSection(
              title: '9. Third-Party Services and Links',
              content:
                  'The app may rely on third-party services or link to external websites. Their handling of information is governed by their own privacy policies. Please review those policies when using their services.',
            ),
            _buildSection(
              title: '10. Changes to This Policy',
              content:
                  'We may update this policy when our services or legal requirements change. We will publish the revised policy on the policy page and update the date above. Please review it periodically.',
            ),
            _buildSection(
              title: '11. Contact Us',
              content:
                  'For privacy questions or requests, email clifton@fosproductions.org.',
            ),
            SizedBox(height: ScreenSize.spacingExtraLarge),
          ],
        ),
      ),
    );
  }

  Widget _buildSection({required String title, required String content}) {
    return Container(
      margin: EdgeInsets.only(bottom: ScreenSize.spacingLarge),
      padding: EdgeInsets.all(ScreenSize.spacingMedium),
      decoration: BoxDecoration(
        color: AppColors.cardBackground,
        borderRadius: BorderRadius.circular(ScreenSize.tileBorderRadius),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: TextStyle(
              fontSize: ScreenSize.textLarge,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          SizedBox(height: ScreenSize.spacingSmall),
          Text(
            content,
            style: TextStyle(
              fontSize: ScreenSize.textMedium,
              color: AppColors.textSecondary,
              height: 1.6,
            ),
          ),
        ],
      ),
    );
  }
}
