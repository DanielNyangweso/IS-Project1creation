document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form.js-account-requirements');

    if (!forms || forms.length === 0) {
        return;
    }

    function setErrorMessage(form, fieldName, messages) {
        var input = form.querySelector('[name="' + fieldName + '"]');
        var error = form.querySelector('[data-error-for="' + fieldName + '"]');

        if (!input || !error) {
            return;
        }

        if (!messages || messages.length === 0) {
            error.textContent = '';
            error.classList.add('hidden');
            input.classList.remove('input-error');
            return;
        }

        error.innerHTML = messages.join('<br>');
        error.classList.remove('hidden');
        input.classList.add('input-error');
    }

    function updateRequirementIndicator(form, reqKey, passed) {
        var element = form.querySelector('[data-req="' + reqKey + '"]');

        if (!element) {
            return;
        }

        element.classList.toggle('req-ok', passed);
        element.classList.toggle('req-missing', !passed);
    }

    function updatePasswordHints(form, value) {
        updateRequirementIndicator(form, 'length', value.length >= 8);
        updateRequirementIndicator(form, 'upper', /[A-Z]/.test(value));
        updateRequirementIndicator(form, 'symbol', /[^A-Za-z0-9]/.test(value));
    }

    function validateFullName(form) {
        var input = form.querySelector('[name="fullname"]');
        var value = input ? input.value.trim() : '';
        var messages = [];

        if (value === '') {
            messages.push('Full name is required.');
        }

        if (!/^\S+\s+\S+.*$/.test(value)) {
            messages.push('Please enter at least two names.');
        }

        setErrorMessage(form, 'fullname', messages);
        return messages.length === 0;
    }

    function validateEmail(form) {
        var input = form.querySelector('[name="email"]');
        var value = input ? input.value.trim() : '';
        var messages = [];

        if (value === '') {
            messages.push('Email is required.');
        }

        if (value.indexOf('@') === -1) {
            messages.push('Email must include the @ symbol.');
        }

        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
            messages.push('Please enter a valid email address.');
        }

        setErrorMessage(form, 'email', messages);
        return messages.length === 0;
    }

    function validatePassword(form) {
        var input = form.querySelector('[name="password"]');
        var value = input ? input.value : '';
        var messages = [];
        var requirementIssues = 0;

        updatePasswordHints(form, value);

        if (value === '') {
            messages.push('Password is required.');
        }

        if (value.length < 8) {
            requirementIssues += 1;
        }

        if (!/[A-Z]/.test(value)) {
            requirementIssues += 1;
        }

        if (!/[^A-Za-z0-9]/.test(value)) {
            requirementIssues += 1;
        }

        if (value !== '' && requirementIssues > 0) {
            messages.push('Please satisfy all password requirements listed above.');
        }

        setErrorMessage(form, 'password', messages);
        return messages.length === 0;
    }

    function validateConfirmPassword(form) {
        var passwordInput = form.querySelector('[name="password"]');
        var confirmInput = form.querySelector('[name="confirm_password"]');
        var passwordValue = passwordInput ? passwordInput.value : '';
        var confirmValue = confirmInput ? confirmInput.value : '';
        var messages = [];

        if (confirmValue === '') {
            messages.push('Please confirm your password.');
        }

        if (confirmValue !== passwordValue) {
            messages.push('Passwords do not match.');
        }

        setErrorMessage(form, 'confirm_password', messages);
        return messages.length === 0;
    }

    forms.forEach(function (form) {
        var fullname = form.querySelector('[name="fullname"]');
        var email = form.querySelector('[name="email"]');
        var password = form.querySelector('[name="password"]');
        var confirmPassword = form.querySelector('[name="confirm_password"]');

        updatePasswordHints(form, password ? password.value : '');

        if (fullname) {
            fullname.addEventListener('input', function () {
                validateFullName(form);
            });
        }

        if (email) {
            email.addEventListener('input', function () {
                validateEmail(form);
            });
        }

        if (password) {
            password.addEventListener('input', function () {
                validatePassword(form);

                if (confirmPassword && confirmPassword.value !== '') {
                    validateConfirmPassword(form);
                }
            });
        }

        if (confirmPassword) {
            confirmPassword.addEventListener('input', function () {
                validateConfirmPassword(form);
            });
        }

        form.addEventListener('submit', function (event) {
            var valid = true;

            valid = validateFullName(form) && valid;
            valid = validateEmail(form) && valid;
            valid = validatePassword(form) && valid;
            valid = validateConfirmPassword(form) && valid;

            if (!valid) {
                event.preventDefault();
            }
        });
    });
});
