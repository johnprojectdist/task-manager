document.addEventListener('DOMContentLoaded', function() {
    // Form validation for login/register forms
    const forms = document.querySelectorAll('.auth-form');
    
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            let isValid = true;
            const inputs = this.querySelectorAll('input[required]');
            
            inputs.forEach(input => {
                if (!input.value.trim()) {
                    input.classList.add('is-invalid');
                    isValid = false;
                } else {
                    input.classList.remove('is-invalid');
                }
            });
            
            // Password confirmation check for register form
            if (this.id === 'register-form') {
                const password = this.querySelector('#password');
                const confirmPassword = this.querySelector('#confirm_password');
                
                if (password.value !== confirmPassword.value) {
                    confirmPassword.classList.add('is-invalid');
                    const errorDiv = confirmPassword.nextElementSibling;
                    if (errorDiv && errorDiv.classList.contains('invalid-feedback')) {
                        errorDiv.textContent = 'Passwords do not match';
                    }
                    isValid = false;
                }
            }
            
            if (!isValid) {
                e.preventDefault();
                
                // Show alert if there are errors
                const alertDiv = document.createElement('div');
                alertDiv.className = 'alert alert-danger mt-3';
                alertDiv.textContent = 'Please fill in all required fields correctly.';
                
                const existingAlert = this.querySelector('.alert');
                if (existingAlert) {
                    existingAlert.replaceWith(alertDiv);
                } else {
                    this.appendChild(alertDiv);
                }
            }
        });
    });
    
    // Show/hide password toggle
    const passwordToggles = document.querySelectorAll('.password-toggle');
    
    passwordToggles.forEach(toggle => {
        toggle.addEventListener('click', function() {
            const input = this.previousElementSibling;
            const icon = this.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        });
    });
    
    // Real-time password strength meter for register form
    const passwordInput = document.querySelector('#password');
    if (passwordInput) {
        const strengthMeter = document.createElement('div');
        strengthMeter.className = 'password-strength mt-2';
        strengthMeter.innerHTML = `
            <div class="progress" style="height: 5px;">
                <div class="progress-bar" role="progressbar" style="width: 0%"></div>
            </div>
            <small class="strength-feedback text-muted"></small>
        `;
        passwordInput.parentNode.insertBefore(strengthMeter, passwordInput.nextSibling);
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            const progressBar = strengthMeter.querySelector('.progress-bar');
            const feedback = strengthMeter.querySelector('.strength-feedback');
            
            // Reset
            progressBar.style.width = '0%';
            progressBar.className = 'progress-bar';
            feedback.textContent = '';
            
            if (password.length === 0) return;
            
            // Calculate strength
            let strength = 0;
            let feedbackText = '';
            
            // Length check
            if (password.length >= 8) strength += 25;
            if (password.length >= 12) strength += 25;
            
            // Complexity checks
            if (/[A-Z]/.test(password)) strength += 15;
            if (/[0-9]/.test(password)) strength += 15;
            if (/[^A-Za-z0-9]/.test(password)) strength += 20;
            
            // Cap at 100
            strength = Math.min(strength, 100);
            
            // Update UI
            progressBar.style.width = strength + '%';
            
            if (strength < 40) {
                progressBar.classList.add('bg-danger');
                feedbackText = 'Weak';
            } else if (strength < 70) {
                progressBar.classList.add('bg-warning');
                feedbackText = 'Moderate';
            } else {
                progressBar.classList.add('bg-success');
                feedbackText = 'Strong';
            }
            
            feedback.textContent = feedbackText;
        });
    }
    
    // Switch between login and register forms
    const authLinks = document.querySelectorAll('.auth-switch');
    authLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const target = this.getAttribute('data-target');
            document.querySelectorAll('.auth-card').forEach(card => {
                card.style.display = 'none';
            });
            document.querySelector(target).style.display = 'block';
        });
    });
});