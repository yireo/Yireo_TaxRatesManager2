import {test, HYVA_THEME} from './lib/tax-rates-manager';
import {defineTaxRatesManagerTests} from './lib/tax-rates-manager-tests';

test.describe('Tax rates manager (Hyva)', function () {
    defineTaxRatesManagerTests(HYVA_THEME);
});
