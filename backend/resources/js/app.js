import { moneyInput } from './money-input';
import './navigation-feedback';
import './presentation-boundary';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('crmMoneyInput', moneyInput);
});
