@managing_payment_methods
Feature: Adding a new  Stripe Checkout Session payment method
    In order to allow payment for orders, using the Stripe gateway
    As an Administrator
    I want to add new payment methods to the system

    Background:
        Given the store operates on a single channel in "United States"
        And I am logged in as an administrator

    @api @ui @javascript
    Scenario: Adding a new stripe payment method using authorize
        When I want to create a new payment method with "Stripe Checkout" gateway factory
        And I name it "Stripe Checkout (authorize)" in "English (United States)"
        And I specify its code as "stripe_checkout_authorize_test"
        And I configure it with test stripe gateway data "rk_test_TEST" and "pk_test_TEST"
        And I add a webhook secret key "TEST"
        And I use authorize
        And I add it
        Then I should be notified that it has been successfully created
        And I should see a warning message under the use authorize field
        And the payment method "Stripe Checkout (authorize)" should appear in the registry

    @api @ui @javascript
    Scenario: Adding a new stripe payment method not using authorize
        When I want to create a new payment method with "Stripe Checkout" gateway factory
        And I name it "Stripe Checkout" in "English (United States)"
        And I specify its code as "stripe_checkout_test"
        And I configure it with test stripe gateway data "rk_test_TEST" and "pk_test_TEST"
        And I add a webhook secret key "TEST"
        And I don't use authorize
        And I add it
        Then I should be notified that it has been successfully created
        And I should see a warning message under the use authorize field
        And the payment method "Stripe Checkout" should appear in the registry

    @ui @javascript
    Scenario: Refusing a Restricted API key lacking a permission required by the plugin
        When I want to create a new payment method with "Stripe Checkout" gateway factory
        And I name it "Stripe Checkout (incomplete key)" in "English (United States)"
        And I specify its code as "stripe_checkout_incomplete_key_test"
        And I configure it with test stripe gateway data "rk_test_MISSING_invoice_read" and "pk_test_TEST"
        And I add a webhook secret key "TEST"
        And I try to add it
        Then I should be notified that the Restricted API key lacks the "invoice_read" permission
        And the payment method with name "Stripe Checkout (incomplete key)" should not be added

    @ui @javascript
    Scenario: Adding a Restricted API key granting more permissions than the Sylius Stripe App
        When I want to create a new payment method with "Stripe Checkout" gateway factory
        And I name it "Stripe Checkout (broad key)" in "English (United States)"
        And I specify its code as "stripe_checkout_broad_key_test"
        And I configure it with test stripe gateway data "rk_test_EXTRA_balance_read" and "pk_test_TEST"
        And I add a webhook secret key "TEST"
        And I add it
        Then I should be notified that it has been successfully created
        And I should see a warning that the Restricted API key grants the extra "balance_read" permission

    @ui @javascript
    Scenario: Refusing keys coming from different Stripe modes
        When I want to create a new payment method with "Stripe Checkout" gateway factory
        And I name it "Stripe Checkout (mixed modes)" in "English (United States)"
        And I specify its code as "stripe_checkout_mixed_modes_test"
        And I configure it with test stripe gateway data "rk_test_TEST" and "pk_live_TEST"
        And I add a webhook secret key "TEST"
        And I try to add it
        Then I should be notified that the Restricted API key and the publishable key come from different Stripe modes
        And the payment method with name "Stripe Checkout (mixed modes)" should not be added
