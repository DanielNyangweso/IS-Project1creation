document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('registerForm');

    if (!form) {
        return;
    }

    var fullname = document.getElementById('fullname');
    var email = document.getElementById('email');
    var password = document.getElementById('password');
    var confirmPassword = document.getElementById('confirm_password');
    var reqLength = document.getElementById('req_password_length');
    var reqUpper = document.getElementById('req_password_upper');
    var reqSymbol = document.getElementById('req_password_symbol');

    function setErrorMessages(inputElement, errorId, messages) {
        var errorElement = document.getElementById(errorId);

        if (!inputElement || !errorElement) {
            return;
        }

        if (!messages || messages.length === 0) {
            errorElement.textContent = '';
            errorElement.classList.add('hidden');
            inputElement.classList.remove('input-error');
            return;
        }

        errorElement.innerHTML = messages.join('<br>');
        errorElement.classList.remove('hidden');
        inputElement.classList.add('input-error');
    }

    function updateRequirementIndicator(element, passed) {
        if (!element) {
            return;
        }

        element.classList.toggle('req-ok', passed);
        element.classList.toggle('req-missing', !passed);
    }

    function updatePasswordRequirementHints(value) {
        updateRequirementIndicator(reqLength, value.length >= 8);
        updateRequirementIndicator(reqUpper, /[A-Z]/.test(value));
        updateRequirementIndicator(reqSymbol, /[^A-Za-z0-9]/.test(value));
    }

    function validateFullname() {
        var value = fullname.value.trim();
        var messages = [];

        if (value === '') {
            messages.push('Full name is required.');
        }

        if (!/^\S+\s+\S+.*$/.test(value)) {
            messages.push('Please enter at least two names.');
        }

        setErrorMessages(fullname, 'err_fullname', messages);
        return messages.length === 0;
    }

    function validateEmail() {
        var value = email.value.trim();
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

        setErrorMessages(email, 'err_email', messages);
        return messages.length === 0;
    }

    function validatePassword() {
        var value = password.value;
        var messages = [];
        var requirementIssues = 0;

        updatePasswordRequirementHints(value);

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

        setErrorMessages(password, 'err_password', messages);
        return messages.length === 0;
    }

    function validateConfirmPassword() {
        var value = confirmPassword.value;
        var messages = [];

        if (value === '') {
            messages.push('Please confirm your password.');
        }

        if (value !== password.value) {
            messages.push('Passwords do not match.');
        }

        setErrorMessages(confirmPassword, 'err_confirm_password', messages);
        return messages.length === 0;
    }

    fullname.addEventListener('input', validateFullname);
    email.addEventListener('input', validateEmail);
    password.addEventListener('input', function () {
        validatePassword();

        if (confirmPassword.value !== '') {
            validateConfirmPassword();
        }
    });
    confirmPassword.addEventListener('input', validateConfirmPassword);

    updatePasswordRequirementHints('');

    form.addEventListener('submit', function (event) {
        var valid = true;

        valid = validateFullname() && valid;
        valid = validateEmail() && valid;
        valid = validatePassword() && valid;
        valid = validateConfirmPassword() && valid;

        if (!valid) {
            event.preventDefault();
        }
    });
});
