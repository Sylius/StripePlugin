<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Behat\Context\Ui\Admin;

use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Tests\FluxSE\SyliusStripePlugin\Behat\Page\Admin\PaymentMethod\CreatePageInterface;
use Webmozart\Assert\Assert;

class ManagingPaymentMethodsContext implements Context
{
    public function __construct(
        private CreatePageInterface $createPage,
    ) {
    }

    #[When('I configure it with test stripe gateway data :secretKey and :publishableKey')]
    public function iConfigureItWithTestStripeGatewayData(string $secretKey, string $publishableKey): void
    {
        $this->createPage->setStripeSecretKey($secretKey);
        $this->createPage->setStripePublishableKey($publishableKey);
    }

    #[When('I add a webhook secret key :webhookKey')]
    public function iAddAWebhookSecretKey(string $webhookKey): void
    {
        $this->createPage->addStripeWebhookSecretKey($webhookKey);
    }

    #[When('I use authorize')]
    public function iUseAuthorize(): void
    {
        $this->createPage->setStripeIsAuthorized(true);
    }

    #[When('I don\'t use authorize')]
    public function iDontUseAuthorize(): void
    {
        $this->createPage->setStripeIsAuthorized(false);
    }

    #[Then('I should be notified that the Restricted API key lacks the :permission permission')]
    public function iShouldBeNotifiedThatTheRestrictedApiKeyLacksThePermission(string $permission): void
    {
        Assert::contains($this->createPage->getStripeSecretKeyValidationMessage(), sprintf('lacks permissions required by the plugin (%s)', $permission));
    }

    #[Then('I should be notified that the Restricted API key and the publishable key come from different Stripe modes')]
    public function iShouldBeNotifiedThatTheKeysComeFromDifferentStripeModes(): void
    {
        Assert::contains($this->createPage->getStripeSecretKeyValidationMessage(), 'must come from the same Stripe mode');
    }

    #[Then('I should see a warning that the Restricted API key grants the extra :permission permission')]
    public function iShouldSeeAWarningThatTheRestrictedApiKeyGrantsTheExtraPermission(string $permission): void
    {
        $alert = $this->createPage->getStripeSecretKeyPermissionAlert('extra-permissions');

        Assert::notNull($alert, 'The extra permissions warning is not displayed.');
        Assert::contains($alert, sprintf('does not request (%s)', $permission));
    }

    #[Given('/^I should see a warning message under the use authorize field$/')]
    public function iShouldSeeAWarningMessageUnderTheUseAuthorizeField(): void
    {
        Assert::true($this->createPage->isUseAuthorizeWarningMessageDisplayed());
    }
}
