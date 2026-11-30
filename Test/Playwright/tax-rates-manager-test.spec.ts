import {test, LUMA_THEME} from './lib/tax-rates-manager';
import {defineTaxRatesManagerTests} from './lib/tax-rates-manager-tests';

test.describe('Tax rates manager (Luma)', function () {
    defineTaxRatesManagerTests(LUMA_THEME);
});
