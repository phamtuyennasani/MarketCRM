import { moneyInput } from './money-input';
import './navigation-feedback';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('crmMoneyInput', moneyInput);
});
