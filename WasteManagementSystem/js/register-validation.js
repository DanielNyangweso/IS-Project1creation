document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('registerForm');

    if (!form) {
        return;
    }

    var fullname = document.getElementById('fullname');
    var email = document.getElementById('email');
    var password = document.getElementById('password');
    var confirmPassword = document.getElementById('confirm_password');

    function setError(inputElement, errorId, message) {
        var errorElement = document.getElementById(errorId);

        if (!inputElement || !errorElement) {
            return;
        }

        if (message === '') {
            errorElement.textContent = '';
            errorElement.classList.add('hidden');
            inputElement.classList.remove('input-error');
            return;
        }

        errorElement.textContent = message;
        errorElement.classList.remove('hidden');
        inputElement.classList.add('input-error');
    }

    function validateFullname() {
        var value = fullname.value.trim();

        if (value === '') {
            setError(fullname, 'err_fullname', 'Full name is required.');
            return false;
        }

        if (!/^\S+\s+\S+.*$/.test(value)) {
            setError(fullname, 'err_fullname', 'Please enter at least two names.');
            return false;
        }

        setError(fullname, 'err_fullname', '');
        return true;
    }

    function validateEmail() {
        var value = email.value.trim();

        if (value === '') {
            setError(email, 'err_email', 'Email is required.');
            return false;
        }

        if (value.indexOf('@') === -1) {
            setError(email, 'err_email', 'Email must include the @ symbol.');
            return false;
        }

        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
            setError(email, 'err_email', 'Please enter a valid email address.');
            return false;
        }

        setError(email, 'err_email', '');
        return true;
    }

    function validatePassword() {
        var value = password.value;

        if (value === '') {
            setError(password, 'err_password', 'Password is required.');
            return false;
        }

        if (value.length < 8) {
            setError(password, 'err_password', 'Password must be at least 8 characters.');
            return false;
        }

        if (!/[A-Z]/.test(value)) {
            setError(password, 'err_password', 'Password must include at least one uppercase letter.');
            return false;
        }

        if (!/[^A-Za-z0-9]/.test(value)) {
            setError(password, 'err_password', 'Password must include at least one symbol.');
            return false;
        }

        setError(password, 'err_password', '');
        return true;
    }

    function validateConfirmPassword() {
        var value = confirmPassword.value;

        if (value === '') {
            setError(confirmPassword, 'err_confirm_password', 'Please confirm your password.');
            return false;
        }

        if (value !== password.value) {
            setError(confirmPassword, 'err_confirm_password', 'Passwords do not match.');
            return false;
        }

        setError(confirmPassword, 'err_confirm_password', '');
        return true;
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
