// Fichier: assets/js/app.js
// Fonctions utilitaires globales

const App = {
    // Configuration
    config: {
        apiUrl: '../api/',
        debounceDelay: 300
    },

    // Utilitaires
    utils: {
        // Formatage date
        formatDate: (dateString) => {
            const date = new Date(dateString);
            return date.toLocaleDateString('fr-FR', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            });
        },

        // Formatage montant
        formatMoney: (amount) => {
            return new Intl.NumberFormat('fr-FR').format(amount) + ' FCFA';
        },

        // Debounce pour les recherches
        debounce: (func, wait) => {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        },

        // Validation email
        isValidEmail: (email) => {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        }
    },

    // Notifications
    notification: {
        show: (message, type = 'success', duration = 5000) => {
            const container = document.querySelector('.toast-container') || (() => {
                const div = document.createElement('div');
                div.className = 'toast-container';
                document.body.appendChild(div);
                return div;
            })();

            const toast = document.createElement('div');
            toast.className = toast ${type};
            
            const icons = {
                success: 'check-circle',
                error: 'exclamation-circle',
                warning: 'exclamation-triangle',
                info: 'info-circle'
            };

            toast.innerHTML = 
                <i class="fas fa-${icons[type]}" style="color: var(--${type === 'error' ? 'danger' : type})"></i>
                <span>${message}</span>
                <button onclick="this.parentElement.remove()" style="margin-left: auto; background: none; border: none; cursor: pointer;">
                    <i class="fas fa-times" style="color: #94a3b8;"></i>
                </button>
            ;

            container.appendChild(toast);

            if (duration > 0) {
                setTimeout(() => {
                    toast.style.opacity = '0';
                    toast.style.transform = 'translateX(100%)';
                    setTimeout(() => toast.remove(), 300);
                }, duration);
            }
        }
    },

    // API Helper
    api: {
        get: async (endpoint) => {
            try {
                const response = await fetch(App.config.apiUrl + endpoint);
                return await response.json();
            } catch (error) {
                App.notification.show('Erreur de connexion', 'error');
                throw error;
            }
        },

        post: async (endpoint, data) => {
            try {
                const response = await fetch(App.config.apiUrl + endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data)
                });
                return await response.json();
            } catch (error) {
                App.notification.show('Erreur de connexion', 'error');
                throw error;
            }
        },

        put: async (endpoint, data) => {
            try {
                const response = await fetch(App.config.apiUrl + endpoint, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data)
                });
                return await response.json();
            } catch (error) {
                App.notification.show('Erreur de connexion', 'error');
                throw error;
            }
        },
        delete: async (endpoint) => {
            try {
                const response = await fetch(App.config.apiUrl + endpoint, {
                    method: 'DELETE'
                });
                return await response.json();
            } catch (error) {
                App.notification.show('Erreur de connexion', 'error');
                throw error;
            }
        }
    },

    // Modal system
    modal: {
        open: (id) => {
            const modal = document.getElementById(id);
            if (modal) {
                modal.classList.add('active');
                document.body.style.overflow = 'hidden';
            }
        },

        close: (id) => {
            const modal = document.getElementById(id);
            if (modal) {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }
        },

        closeAll: () => {
            document.querySelectorAll('.modal.active').forEach(modal => {
                modal.classList.remove('active');
            });
            document.body.style.overflow = '';
        }
    },

    // Confirmation dialog
    confirm: (message, callback) => {
        if (confirm(message)) {
            callback();
        }
    },

    // Initialize
    init: () => {
        // Fermer les modals en cliquant à l'extérieur
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal')) {
                e.target.classList.remove('active');
                document.body.style.overflow = '';
            }
        });

        // Échap pour fermer les modals
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                App.modal.closeAll();
            }
        });

        console.log('App initialized');
    }
};

// Initialisation au chargement
document.addEventListener('DOMContentLoaded', App.init);