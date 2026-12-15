/**
 * Swaps a server-rendered checkout step placeholder ([data-checkout-placeholder]) for the real
 * Knockout step once that step is rendered. Initialised through data-mage-init on the placeholder,
 * so nothing loads when the placeholders are disabled.
 */
define([
    'rjsResolver',
    'Magento_Checkout/js/model/step-navigator',
    'Magento_Ui/js/model/messageList',
], function (resolver, stepNavigator, messageList) {
    'use strict';

    const prerenderedClass = 'cs-checkout--prerendered';
    const defaultScope = '#checkout';
    const loaderSelector =
        '.loading-mask:not(#checkout-loader):not([data-role="main-css-loader"]):not([style*="display: none"])';
    const hiddenStepSelector = '.opc > li[style*="display: none"]';
    const checkInterval = 150;
    const renderedOptions = {};
    const watchers = {};
    let activated = false;

    /**
     * @param {Object} config
     * @param {string} config.step Step code registered in the step navigator
     * @param {string[]} config.selectors CSS selectors (inside the scope) that must all match once the step is rendered
     * @param {string} [config.scope='#checkout'] Element the selectors are looked up in; the placeholders are outside it
     * @returns {void}
     */
    function init(config) {
        renderedOptions[config.step] = {
            selectors: config.selectors,
            scope: config.scope || defaultScope,
        };

        if (activated) {
            stepNavigator
                .steps()
                .filter((step) => step.code === config.step && step.isVisible())
                .forEach(_onStepVisible);

            return;
        }

        _activate();
    }

    function _getPlaceholders(step) {
        const selector = step
            ? `[data-checkout-placeholder="${step}"]`
            : '[data-checkout-placeholder]';

        return [...document.querySelectorAll(selector)];
    }

    function _isRendered(options) {
        const scope = document.querySelector(options.scope);

        return (
            !!scope &&
            options.selectors.every((selector) => scope.querySelector(selector)) &&
            ![...document.querySelectorAll(loaderSelector)].some((loader) => !loader.closest(hiddenStepSelector))
        );
    }

    function _stopWatching(step) {
        const watcher = watchers[step];

        if (!watcher) {
            return;
        }

        clearInterval(watcher.timer);
        delete watchers[step];
    }

    function _remove(placeholder) {
        const checkout = document.getElementById('checkout');

        _stopWatching(placeholder.getAttribute('data-checkout-placeholder'));
        placeholder.remove();

        if (!checkout || _getPlaceholders().length) {
            return;
        }

        [...checkout.classList]
            .filter((className) => className.startsWith(prerenderedClass))
            .forEach((className) => checkout.classList.remove(className));
        document.body.classList.remove(prerenderedClass);
    }

    function _removeOthers(step) {
        _getPlaceholders()
            .filter((placeholder) => placeholder.getAttribute('data-checkout-placeholder') !== step)
            .forEach(_remove);
    }

    function _removeIfRendered(step) {
        const watcher = watchers[step];
        const placeholder = _getPlaceholders(step)[0];

        if (!watcher || !placeholder) {
            _stopWatching(step);

            return;
        }

        if (_isRendered(watcher.options)) {
            _remove(placeholder);
        }
    }

    function _watchRendering(step) {
        const options = renderedOptions[step];

        if (!options || !_getPlaceholders(step).length || watchers[step]) {
            return;
        }

        watchers[step] = {
            options,
            timer: setInterval(() => _removeIfRendered(step), checkInterval),
        };
    }

    function _onStepVisible(step) {
        if (_getPlaceholders(step.code).length) {
            _removeOthers(step.code);
        }

        resolver(() => {
            if (step.isVisible()) {
                _removeOthers(step.code);
                _watchRendering(step.code);
            }
        });
    }

    function _watchStep(step) {
        if (step.placeholderWatched) {
            return;
        }

        step.placeholderWatched = true;
        step.isVisible.subscribe((isVisible) => isVisible && _onStepVisible(step));

        if (step.isVisible()) {
            _onStepVisible(step);
        }
    }

    function _removeAllOnError(errorMessages) {
        if (errorMessages.length) {
            _getPlaceholders().forEach(_remove);
        }
    }

    function _activate() {
        activated = true;
        stepNavigator.steps().forEach(_watchStep);
        stepNavigator.steps.subscribe((steps) => steps.forEach(_watchStep));
        messageList.errorMessages.subscribe(_removeAllOnError);
        _removeAllOnError(messageList.errorMessages());
    }

    return init;
});
