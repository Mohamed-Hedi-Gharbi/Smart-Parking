/**
 * Smart Parking - Custom JavaScript
 * Author: Smart Parking Team
 * Version: 1.0.0
 */

(function() {
    'use strict';

    // ========================================
    // Auto-dismiss alerts after 5 seconds
    // ========================================
    const autoDismissAlerts = () => {
        const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
        alerts.forEach(alert => {
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }, 5000);
        });
    };

    // ========================================
    // Form validation
    // ========================================
    const initFormValidation = () => {
        const forms = document.querySelectorAll('.needs-validation');
        
        Array.from(forms).forEach(form => {
            form.addEventListener('submit', event => {
                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    };

    // ========================================
    // Password strength indicator
    // ========================================
    const initPasswordStrength = () => {
        const passwordInputs = document.querySelectorAll('input[type="password"][name*="password"]:not([name*="confirm"])');
        
        passwordInputs.forEach(input => {
            const strengthIndicator = document.createElement('div');
            strengthIndicator.className = 'password-strength mt-2';
            strengthIndicator.style.display = 'none';
            input.parentNode.appendChild(strengthIndicator);
            
            input.addEventListener('input', () => {
                const password = input.value;
                const strength = calculatePasswordStrength(password);
                
                if (password.length > 0) {
                    strengthIndicator.style.display = 'block';
                    strengthIndicator.innerHTML = `
                        <div class="progress" style="height: 5px;">
                            <div class="progress-bar bg-${strength.color}" 
                                 style="width: ${strength.percentage}%"></div>
                        </div>
                        <small class="text-${strength.color}">${strength.text}</small>
                    `;
                } else {
                    strengthIndicator.style.display = 'none';
                }
            });
        });
    };

    const calculatePasswordStrength = (password) => {
        let strength = 0;
        
        if (password.length >= 8) strength += 25;
        if (password.match(/[a-z]/)) strength += 25;
        if (password.match(/[A-Z]/)) strength += 25;
        if (password.match(/[0-9]/)) strength += 12.5;
        if (password.match(/[^a-zA-Z0-9]/)) strength += 12.5;
        
        if (strength < 50) {
            return { percentage: strength, color: 'danger', text: 'Faible' };
        } else if (strength < 75) {
            return { percentage: strength, color: 'warning', text: 'Moyen' };
        } else {
            return { percentage: strength, color: 'success', text: 'Fort' };
        }
    };

    // ========================================
    // Confirm dialogs
    // ========================================
    const initConfirmDialogs = () => {
        const confirmButtons = document.querySelectorAll('[data-confirm]');
        
        confirmButtons.forEach(button => {
            button.addEventListener('click', (e) => {
                const message = button.getAttribute('data-confirm');
                if (!confirm(message)) {
                    e.preventDefault();
                    return false;
                }
            });
        });
    };

    // ========================================
    // Tooltips initialization
    // ========================================
    const initTooltips = () => {
        const tooltipTriggerList = [].slice.call(
            document.querySelectorAll('[data-bs-toggle="tooltip"]')
        );
        tooltipTriggerList.map(tooltipTriggerEl => {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    };

    // ========================================
    // Popovers initialization
    // ========================================
    const initPopovers = () => {
        const popoverTriggerList = [].slice.call(
            document.querySelectorAll('[data-bs-toggle="popover"]')
        );
        popoverTriggerList.map(popoverTriggerEl => {
            return new bootstrap.Popover(popoverTriggerEl);
        });
    };

    // ========================================
    // Character counter for textareas
    // ========================================
    const initCharacterCounter = () => {
        const textareas = document.querySelectorAll('textarea[maxlength]');
        
        textareas.forEach(textarea => {
            const maxLength = textarea.getAttribute('maxlength');
            const counter = document.createElement('small');
            counter.className = 'text-muted character-counter';
            textarea.parentNode.appendChild(counter);
            
            const updateCounter = () => {
                const remaining = maxLength - textarea.value.length;
                counter.textContent = `${remaining} caractères restants`;
                
                if (remaining < 50) {
                    counter.classList.add('text-warning');
                } else {
                    counter.classList.remove('text-warning');
                }
            };
            
            textarea.addEventListener('input', updateCounter);
            updateCounter();
        });
    };

    // ========================================
    // Smooth scroll to top
    // ========================================
    const initScrollToTop = () => {
        const scrollButton = document.createElement('button');
        scrollButton.innerHTML = '<i class="fas fa-arrow-up"></i>';
        scrollButton.className = 'btn btn-primary btn-scroll-top';
        scrollButton.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            display: none;
            z-index: 1000;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            box-shadow: 0 4px 12px rgba(0,0,0,.15);
        `;
        
        document.body.appendChild(scrollButton);
        
        window.addEventListener('scroll', () => {
            if (window.pageYOffset > 300) {
                scrollButton.style.display = 'block';
            } else {
                scrollButton.style.display = 'none';
            }
        });
        
        scrollButton.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    };

    // ========================================
    // Copy to clipboard
    // ========================================
    const initCopyToClipboard = () => {
        const copyButtons = document.querySelectorAll('[data-copy]');
        
        copyButtons.forEach(button => {
            button.addEventListener('click', async () => {
                const textToCopy = button.getAttribute('data-copy');
                
                try {
                    await navigator.clipboard.writeText(textToCopy);
                    
                    const originalText = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check"></i> Copié !';
                    button.classList.add('btn-success');
                    
                    setTimeout(() => {
                        button.innerHTML = originalText;
                        button.classList.remove('btn-success');
                    }, 2000);
                } catch (err) {
                    console.error('Erreur lors de la copie:', err);
                }
            });
        });
    };

    // ========================================
    // Date/Time pickers enhancement
    // ========================================
    const initDateTimePickers = () => {
        const dateInputs = document.querySelectorAll('input[type="datetime-local"]');
        
        dateInputs.forEach(input => {
            // Set min date to now if not set
            if (!input.hasAttribute('min')) {
                const now = new Date();
                now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
                input.min = now.toISOString().slice(0, 16);
            }
        });
    };

    // ========================================
    // Loading state for forms
    // ========================================
    const initFormLoadingState = () => {
        const forms = document.querySelectorAll('form');
        
        forms.forEach(form => {
            form.addEventListener('submit', function() {
                const submitButton = form.querySelector('button[type="submit"]');
                if (submitButton && form.checkValidity()) {
                    submitButton.disabled = true;
                    submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Chargement...';
                }
            });
        });
    };

    // ========================================
    // Auto-format phone numbers
    // ========================================
    const initPhoneFormatting = () => {
        const phoneInputs = document.querySelectorAll('input[type="tel"]');
        
        phoneInputs.forEach(input => {
            input.addEventListener('input', (e) => {
                let value = e.target.value.replace(/\D/g, '');
                
                // Format: +33 6 12 34 56 78
                if (value.startsWith('33')) {
                    value = '+33 ' + value.slice(2).replace(/(\d{1})(\d{2})(\d{2})(\d{2})(\d{2})/, '$1 $2 $3 $4 $5');
                } else if (value.startsWith('0')) {
                    value = value.replace(/(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/, '$1 $2 $3 $4 $5');
                }
                
                e.target.value = value.trim();
            });
        });
    };

    // ========================================
    // Initialize all features
    // ========================================
    const init = () => {
        autoDismissAlerts();
        initFormValidation();
        initPasswordStrength();
        initConfirmDialogs();
        initTooltips();
        initPopovers();
        initCharacterCounter();
        initScrollToTop();
        initCopyToClipboard();
        initDateTimePickers();
        initFormLoadingState();
        initPhoneFormatting();
        
        console.log('Smart Parking JavaScript initialized');
    };

    // ========================================
    // Run when DOM is ready
    // ========================================
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
