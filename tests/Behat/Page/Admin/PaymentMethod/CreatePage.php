<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Behat\Page\Admin\PaymentMethod;

use Behat\Mink\Exception\ElementNotFoundException;
use Sylius\Behat\Page\Admin\PaymentMethod\CreatePage as BaseCreatePage;

final class CreatePage extends BaseCreatePage implements CreatePageInterface
{
    protected function getDefinedElements(): array
    {
        return array_merge(parent::getDefinedElements(), [
            'add_webhook_secret_key' => '[data-test-add-webhook-secret-key]',
            'webhook_secret_key' => '[data-test-webhook-secret-key]:contains("%name%")',
            'webhook_secret_key_added' => '[data-test-webhook-secret-key]:last-child [data-test-webhook-secret-key]',
            'webhook_secret_key_delete' => '[data-test-webhook-secret-key]:contains("%name%") button[data-test-delete-webhook-secret-key]',
            'webhook_secret_key_last' => '[data-test-webhook-secret-key]:last-child',
            'use_authorize_info' => '[data-test-use-authorize-info]',
            'use_authorize' => '[data-test-use-authorize]',
            'secret_key_permission_check' => '[data-test-secret-key-permission-check="%type%"]',
        ]);
    }

    public function setStripeSecretKey(string $secretKey): void
    {
        $this->getDocument()->fillField('Restricted API key', $secretKey);
    }

    public function setStripePublishableKey(string $publishableKey): void
    {
        $this->getDocument()->fillField('Publishable key', $publishableKey);
    }

    /**
     * @throws ElementNotFoundException
     */
    public function addStripeWebhookSecretKey(string $webhookSecretKey): void
    {
        $this->waitForElement(5, 'add_webhook_secret_key');
        $this->getElement('add_webhook_secret_key')->click();

        $this->waitForElement(5, 'webhook_secret_key_added');

        $input = $this->getElement('webhook_secret_key_last')->find('css', 'input');

        if (null === $input) {
            throw new ElementNotFoundException($this->getSession(), 'input', 'css', 'input');
        }

        $input->setValue($webhookSecretKey);
    }

    /**
     * @throws ElementNotFoundException
     */
    public function setStripeIsAuthorized(bool $isAuthorized): void
    {
        if ($isAuthorized) {
            $this->getElement('use_authorize')->check();
        } else {
            $this->getElement('use_authorize')->uncheck();
        }
    }

    /**
     * @throws ElementNotFoundException
     */
    public function isUseAuthorizeWarningMessageDisplayed(): bool
    {
        return $this->getElement('use_authorize_info')->isVisible();
    }

    /**
     * @throws ElementNotFoundException
     */
    public function getStripeSecretKeyValidationMessage(): string
    {
        // The closest ancestor of the field holding a validation message, without leaving the form.
        $element = $this->getDocument()->findField('Restricted API key');
        while (null !== $element && 'form' !== $element->getTagName() && null === $element->find('css', '.invalid-feedback')) {
            $element = $element->getParent();
        }

        $message = null === $element || 'form' === $element->getTagName() ? null : $element->find('css', '.invalid-feedback');
        if (null === $message) {
            throw new ElementNotFoundException($this->getSession(), 'Validation message', 'css', '.invalid-feedback');
        }

        return $message->getText();
    }

    public function getStripeSecretKeyPermissionAlert(string $type): ?string
    {
        if (!$this->hasElement('secret_key_permission_check', ['%type%' => $type])) {
            return null;
        }

        return $this->getElement('secret_key_permission_check', ['%type%' => $type])->getText();
    }

    /**
     * @param array<mixed> $parameters
     */
    private function waitForElement(
        int $timeout,
        string $elementName,
        array $parameters = [],
        bool $shouldExist = true,
    ): void {
        $this->getDocument()->waitFor(
            $timeout,
            fn (): bool => $shouldExist && $this->hasElement($elementName, $parameters),
        );
    }
}
