(function () {
    const VALID_PATTERN = /^(\d{1,12}|\d{1,3}(\.\d{3}){1,3})$/;
    const SELECTOR = 'input.nominal-format, input.nominal-input, input[name="nominal"], input[name="biaya_pendaftaran"], input[name="diskon_nominal"]';

    function stripRpPrefix(raw) {
        return raw.replace(/^rp\.?\s*/i, '').trim();
    }

    function formatDigits(digits) {
        if (!digits) return '';
        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    /**
     * Check whether a string is a valid nominal representation:
     * - empty string is handled by required/nullable rules
     * - optional leading "Rp" / "Rp."
     * - pure digits (1..12) or Indonesian thousand-grouped (1..3.(3){1..3})
     */
    function isValidNominal(raw) {
        if (raw === null || raw === undefined) return true;
        const trimmed = raw.toString().trim();
        if (trimmed === '') return true;
        const withoutPrefix = stripRpPrefix(trimmed);
        return VALID_PATTERN.test(withoutPrefix);
    }

    function normalizeForSubmit(raw) {
        if (raw === null || raw === undefined) return '';
        const trimmed = raw.toString().trim();
        if (trimmed === '') return '';
        const withoutPrefix = stripRpPrefix(trimmed);
        if (VALID_PATTERN.test(withoutPrefix)) {
            return withoutPrefix.replace(/\./g, '');
        }
        // Leave invalid input untouched so server also sees raw value
        return trimmed;
    }

    /**
     * Count digits before a given character position in string s.
     */
    function countDigitsBefore(str, pos) {
        let count = 0;
        for (let i = 0; i < Math.min(pos, str.length); i++) {
            if (/\d/.test(str[i])) count++;
        }
        return count;
    }

    /**
     * Find the character index in formatted string corresponding to `targetDigitCount` digits from the start.
     */
    function findCursorForDigitCount(formatted, targetDigitCount) {
        if (targetDigitCount <= 0) return 0;
        let seen = 0;
        for (let i = 0; i < formatted.length; i++) {
            if (/\d/.test(formatted[i])) {
                seen++;
                if (seen === targetDigitCount) return i + 1;
            }
        }
        return formatted.length;
    }

    function getErrorEl(input) {
        let el = input.parentElement ? input.parentElement.querySelector('[data-nominal-error]') : null;
        if (!el && input.id) {
            el = document.querySelector(`[data-nominal-error-for="${input.id}"]`);
        }
        if (!el) {
            el = document.createElement('p');
            el.setAttribute('data-nominal-error', 'true');
            if (input.id) el.setAttribute('data-nominal-error-for', input.id);
            el.className = 'mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400';
            if (input.parentElement) {
                input.parentElement.appendChild(el);
            }
        }
        return el;
    }

    function showError(input, message) {
        const el = getErrorEl(input);
        if (el) {
            el.textContent = message;
            el.classList.remove('hidden');
        }
        input.setAttribute('aria-invalid', 'true');
        input.dataset.nominalInvalid = 'true';
        input.classList.add('border-rose-500');
    }

    function clearError(input) {
        const el = input.parentElement ? input.parentElement.querySelector('[data-nominal-error]') : null;
        const elByFor = input.id ? document.querySelector(`[data-nominal-error-for="${input.id}"]`) : null;
        if (el) {
            el.textContent = '';
            el.classList.add('hidden');
        }
        if (elByFor) {
            elByFor.textContent = '';
            elByFor.classList.add('hidden');
        }
        input.removeAttribute('aria-invalid');
        delete input.dataset.nominalInvalid;
        input.classList.remove('border-rose-500');
    }

    function formatRupiah(value) {
        if (value === null || value === undefined) return '';
        const raw = value.toString().trim();
        if (!raw) return '';
        const withoutPrefix = stripRpPrefix(raw);
        if (!VALID_PATTERN.test(withoutPrefix)) {
            return raw;
        }
        return formatDigits(withoutPrefix.replace(/\./g, ''));
    }

    function handleInput(input, event) {
        if (input.type === 'number') {
            input.type = 'text';
            input.setAttribute('inputmode', 'numeric');
        }

        const raw = input.value;
        const trimmed = raw.trim();

        if (trimmed === '') {
            clearError(input);
            return;
        }

        const withoutPrefix = stripRpPrefix(trimmed);
        // Only dots inserted by the formatter may be removed when reformatting:
        // Accept either pure digits + formatter dots (e.g. "5.0000" when typing 5th digit
        // OR "500.00" when backspacing / editing in the middle of "5.000.000")
        // ONLY if the user did NOT enter a decimal pattern like "12.50" directly!
        const lastFormatted = input.dataset.lastFormatted || '';
        const onlyDigitsAndDots = /^[\d.]+$/.test(withoutPrefix);
        const looksLikePaste = Math.abs(raw.length - lastFormatted.length) > 1;
        // Reformat only after a deletion or after inserting plain digits. A typed or
        // pasted "." must never be silently removed (e.g. 50000.5 -> 500005).
        const inputType = (event && event.inputType) || '';
        const digitEdit = inputType.startsWith('delete')
            || (inputType.startsWith('insert') && /^\d+$/.test(event.data || ''));
        const isTypingReformat = onlyDigitsAndDots && !looksLikePaste && digitEdit && lastFormatted.includes('.') && input.dataset.nominalInvalid !== 'true';
        const isValidNow = VALID_PATTERN.test(withoutPrefix);

        if (!isValidNow && !isTypingReformat) {
            // Invalid character, minus, decimal paste (e.g. 12.50 / 12,50), letters, emoji, spaces, or >12 digits.
            // Do NOT silently strip! Keep raw value, show error, block submit.
            const tooLong = /^\d+$/.test(withoutPrefix.replace(/\./g, '')) && withoutPrefix.replace(/\./g, '').length > 12;
            showError(
                input,
                tooLong
                    ? 'Nominal maksimal 12 digit.'
                    : 'Format nominal tidak valid. Gunakan angka bulat tanpa tanda minus, desimal, atau huruf.'
            );
            input.dataset.lastFormatted = raw;
            return;
        }

        const digits = withoutPrefix.replace(/\./g, '');
        if (digits.length > 12) {
            showError(input, 'Nominal maksimal 12 digit.');
            input.dataset.lastFormatted = raw;
            return;
        }

        // Format and preserve cursor accurately based on digit count before cursor
        const selStart = input.selectionStart;
        const digitsBeforeCursor = selStart !== null ? countDigitsBefore(raw, selStart) : digits.length;
        const formatted = formatDigits(digits);

        input.value = formatted;
        input.dataset.lastFormatted = formatted;
        clearError(input);

        if (selStart !== null && document.activeElement === input) {
            const nextPos = findCursorForDigitCount(formatted, digitsBeforeCursor);
            try {
                input.setSelectionRange(nextPos, nextPos);
            } catch (_) {}
        }
    }

    // Track last valid formatted value on focus & init
    function initInput(input) {
        if (input.dataset.nominalInit) return;
        input.dataset.nominalInit = 'true';
        if (input.value && isValidNominal(input.value)) {
            input.value = formatRupiah(input.value);
            input.dataset.lastFormatted = input.value;
        } else {
            input.dataset.lastFormatted = input.value || '';
        }
    }

    function initAll() {
        document.querySelectorAll(SELECTOR).forEach(initInput);
    }

    document.addEventListener('DOMContentLoaded', initAll);

    document.addEventListener('focusin', function (e) {
        if (e.target && e.target.matches(SELECTOR)) {
            initInput(e.target);
        }
    });

    document.addEventListener('input', function (e) {
        if (e.target && e.target.matches(SELECTOR)) {
            handleInput(e.target, e);
        }
    });

    document.addEventListener('submit', function (e) {
        if (!e.target || e.target.tagName !== 'FORM') return;
        const inputs = e.target.querySelectorAll(SELECTOR);
        let hasInvalid = false;

        inputs.forEach(input => {
            if (!isValidNominal(input.value)) {
                hasInvalid = true;
                const withoutPrefix = stripRpPrefix(input.value.trim());
                const tooLong = /^\d+$/.test(withoutPrefix.replace(/\./g, '')) && withoutPrefix.replace(/\./g, '').length > 12;
                showError(
                    input,
                    tooLong
                        ? 'Nominal maksimal 12 digit.'
                        : 'Format nominal tidak valid. Gunakan angka bulat tanpa tanda minus, desimal, atau huruf.'
                );
            } else {
                input.value = normalizeForSubmit(input.value);
            }
        });

        if (hasInvalid) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true); // capture phase so it runs before any other submit handlers

    window.SIBIMBEL_NOMINAL = {
        formatRupiah,
        isValidNominal,
        normalizeForSubmit,
        handleInput,
        showError,
        clearError,
        initAll,
    };
    window.formatRupiah = formatRupiah;
    window.normalizeNominalForSubmit = normalizeForSubmit;
})();
