import 'package:flutter_stripe/flutter_stripe.dart';

/// Stripe PaymentSheet testing helpers (NO VPN).
///
/// Turn [forceUsBilling] OFF before store release.
/// Affirm/Klarna still need ~$50+ amount — use a higher-priced product to preview those.
class StripeTestConfig {
  /// Prefill US billing so more USD methods can appear in PaymentSheet.
  /// Does not change device country / Google Pay India limits.
  static const bool forceUsBilling = false;

  static BillingDetails? usBillingDetails({String? email}) {
    if (!forceUsBilling) return null;
    return BillingDetails(
      email: email,
      name: 'US Test Buyer',
      phone: '+12125551234',
      address: const Address(
        city: 'New York',
        country: 'US',
        line1: '350 5th Ave',
        line2: '',
        postalCode: '10118',
        state: 'NY',
      ),
    );
  }
}
