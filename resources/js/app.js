/*
 * Composants Alpine de l'application.
 *
 * La Content-Security-Policy interdit `unsafe-eval` : Livewire charge donc la
 * version CSP d'Alpine (config/livewire.php, `csp_safe`), qui n'évalue que des
 * expressions simples dans les attributs (propriété, appel, comparaison, ternaire,
 * affectation). Toute logique plus riche (getter, expression régulière, `??`,
 * plusieurs instructions) doit vivre ici, dans un `Alpine.data()`.
 */

/**
 * Indicateur de force du mot de passe (inscription, réinitialisation, profil).
 * Le mot de passe reste dans le navigateur pendant la frappe : il n'est envoyé au
 * serveur, seule autorité, qu'à l'envoi du formulaire.
 */
const passwordFields = (password, confirmation, minLength, maxLength, maxBytes) => ({
    password,
    confirmation,
    minLength,
    maxLength,
    maxBytes,
    levels: ['Très faible', 'Faible', 'Moyen', 'Fort', 'Très fort'],
    colors: ['bg-danger', 'bg-warning', 'bg-warning', 'bg-success', 'bg-success'],
    edited: false,

    init() {
        Livewire.hook('commit', ({ component, succeed }) => {
            if (component.el.contains(this.$el)) {
                succeed(() => {
                    this.edited = false;
                });
            }
        });
    },

    markEdited() {
        this.edited = true;
    },

    get value() {
        return this.password ?? '';
    },

    get checks() {
        const value = this.value;

        return [
            { label: `${this.minLength} caractères minimum`, ok: value.length >= this.minLength },
            { label: 'Une majuscule', ok: /\p{Lu}/u.test(value) },
            { label: 'Une minuscule', ok: /\p{Ll}/u.test(value) },
            { label: 'Un chiffre', ok: /\p{N}/u.test(value) },
        ];
    },

    get isEmpty() {
        return this.value === '';
    },

    // Même calcul que le serveur : caractères (points de code), puis octets UTF-8 (bcrypt en lit 72).
    get tooLongMessage() {
        const value = this.value;

        if ([...value].length > this.maxLength) {
            return `Le mot de passe ne doit pas dépasser ${this.maxLength} caractères.`;
        }

        if (new TextEncoder().encode(value).length > this.maxBytes) {
            return 'Le mot de passe est trop long : les lettres accentuées et les emojis comptent pour plusieurs caractères. Raccourcissez-le.';
        }

        return '';
    },

    get isValid() {
        return this.tooLongMessage === '' && this.checks.every((check) => check.ok);
    },

    get level() {
        const value = this.value;

        if (value === '') {
            return -1;
        }

        const met = this.checks.filter((check) => check.ok).length;

        if (!this.isValid) {
            return met >= 3 ? 1 : 0;
        }

        const bonus = (/[^\p{L}\p{N}]/u.test(value) ? 1 : 0) + (value.length >= this.minLength + 4 ? 1 : 0);

        return 2 + bonus;
    },

    get levelLabel() {
        return this.levels[this.level] ?? '';
    },

    stepClass(step) {
        return step <= this.level + 1 ? this.colors[this.level] : 'bg-line';
    },

    get matches() {
        return this.confirmation === this.password;
    },

    get hasConfirmation() {
        return (this.confirmation ?? '') !== '';
    },

    get confirmationConflicts() {
        return this.hasConfirmation && !this.matches;
    },

    get confirmationMessage() {
        if (!this.hasConfirmation) {
            return '';
        }

        return this.matches
            ? 'Les deux mots de passe sont identiques.'
            : 'Les deux mots de passe ne sont pas identiques.';
    },

    /**
     * Erreur du dernier envoi : visible tant que l'utilisateur n'a pas retapé le mot
     * de passe depuis la réponse du serveur, puis masquée dès qu'il est valide (sauf
     * si la confirmation ne correspond pas).
     */
    get showServerError() {
        return !this.edited || !this.isValid || this.confirmationConflicts;
    },

    /**
     * Le champ n'est signalé invalide (aria-invalid, référence à l'erreur) que tant que
     * l'erreur du serveur est visible. Appelée par x-effect : relancée à chaque frappe.
     * Sans erreur du serveur, les attributs rendus par Blade sont déjà les bons.
     */
    syncAria() {
        const errorIsVisible = this.showServerError;
        const input = this.$refs.password;

        if (!input || !this.$root.querySelector('#password-error')) {
            return;
        }

        const describedBy = ['password-help', 'password-too-long', 'password-strength'];

        if (errorIsVisible) {
            input.setAttribute('aria-invalid', 'true');
            describedBy.push('password-error');
        } else {
            input.removeAttribute('aria-invalid');
        }

        input.setAttribute('aria-describedby', describedBy.join(' '));
    },
});

/**
 * Fenêtre de confirmation (composant <x-confirm-modal>) : fermée par défaut.
 */
const confirmDialog = (initiallyOpen = false) => ({
    open: initiallyOpen,

    show() {
        this.open = true;
    },

    cancel() {
        this.open = false;
    },
});

/**
 * Fenêtre de suppression du compte : rouverte si le dernier envoi a échoué ;
 * l'annulation efface le mot de passe saisi.
 */
const deleteAccount = (hasErrors) => ({
    ...confirmDialog(hasErrors),

    cancel() {
        this.open = false;
        this.$wire.cancelDeletion();
    },
});

/**
 * Suppression d'un compte depuis l'administration : même fenêtre, rouverte après une
 * adresse de confirmation refusée ; l'annulation vide le champ.
 */
const adminDeleteAccount = (hasErrors) => ({
    ...confirmDialog(hasErrors),

    cancel() {
        this.open = false;
        this.$wire.cancelDeletion();
    },

    /**
     * Adresse refusée (événement `admin-delete-refused` du serveur) : la fenêtre reste
     * ouverte et le focus revient au champ, perdu quand Livewire a remplacé son contenu.
     */
    focusField() {
        this.open = true;
        this.$nextTick(() => requestAnimationFrame(() => this.$refs.confirmationField?.focus()));
    },
});

/**
 * Élément qui prend le focus dès qu'il apparaît (message après une action dont le bouton
 * a disparu : réactivation, désactivation). Il doit porter tabindex="-1".
 */
const focusOnShow = () => ({
    init() {
        this.$nextTick(() => this.$el.focus({ preventScroll: false }));
    },
});

/**
 * Nom affiché dans l'en-tête, mis à jour sans rechargement après une modification
 * du profil. La valeur de départ est lue dans le texte déjà échappé par Blade :
 * aucune donnée utilisateur n'est écrite dans un attribut JavaScript.
 */
const headerName = () => ({
    name: '',

    init() {
        this.name = this.$el.textContent.trim();
    },
});

/**
 * Pastille de la barre repliée : initiale du nom (lien vers le profil) et infobulle avec le
 * nom. Même principe que headerName : le nom de départ est lu dans le texte échappé par Blade.
 */
const userBadge = () => ({
    name: '',

    init() {
        this.name = this.$refs.name.textContent.trim();
    },

    rename(event) {
        this.name = event.detail.name;
    },

    get initial() {
        const [first = ''] = Array.from(this.name.trim());

        return first.toLocaleUpperCase('fr');
    },
});

/**
 * Copie du jeton d'API tout juste créé (page Profil). Le jeton est lu dans le champ
 * (x-ref="token"), jamais écrit dans un attribut JavaScript. Si le presse-papiers est
 * refusé (page non sécurisée, permission), le texte est sélectionné pour une copie manuelle.
 */
const COPY_FEEDBACK_MS = 2000;

const copyToken = () => ({
    label: 'Copier',
    status: '',

    selectToken() {
        this.$refs.token.select();
    },

    async copy() {
        // Le champ est lu AVANT l'attente : après un `await`, les références Alpine ne sont plus fiables.
        const field = this.$refs.token;

        try {
            await navigator.clipboard.writeText(field.value);
            this.label = 'Copié';
            this.status = 'Jeton copié dans le presse-papiers.';
        } catch {
            field.select();
            this.status = 'Copie automatique impossible : le jeton est sélectionné, copiez-le avec Ctrl+C.';
        }

        setTimeout(() => {
            this.label = 'Copier';
        }, COPY_FEEDBACK_MS);
    },
});

/**
 * Barre de progression de l'envoi d'un document (événements d'upload de Livewire).
 */
const uploadProgress = () => ({
    ...focusFirstInvalid(),
    uploading: false,
    progress: 0,

    start() {
        this.uploading = true;
        this.progress = 0;
    },

    update(event) {
        this.progress = event.detail.progress;
    },

    finish() {
        this.uploading = false;
    },
});

/**
 * Choix d'un fichier (composant <x-file-input>) : affiche le nom du fichier choisi, ou
 * « Aucun fichier choisi ». Quand le serveur abandonne le fichier (refusé, déposé, envoi en
 * échec), la propriété Livewire repasse à null : le champ est vidé pour que l'écran ne montre
 * pas un fichier qui ne partira plus.
 */
const fileInput = () => ({
    name: '',

    init() {
        const model = this.$el.dataset.model;

        if (model && this.$wire) {
            this.$wire.$watch(model, (value) => {
                if (!value) {
                    this.clear();
                }
            });
        }
    },

    get label() {
        return this.name === '' ? 'Aucun fichier choisi' : this.name;
    },

    sync() {
        this.name = this.$refs.input.files?.[0]?.name ?? '';
    },

    clear() {
        this.$refs.input.value = '';
        this.name = '';
    },

    /** Fichier refusé par le serveur (événement Livewire `file-input-reset`, même `model`). */
    forget(event) {
        if (event.detail?.model === this.$el.dataset.model) {
            this.clear();
        }
    },
});

/**
 * Liens de pagination : après un changement de page, ramène en haut de la liste
 * (la section qui contient la pagination), ou en haut de la page à défaut.
 */
/**
 * Liens de pagination : remonte en haut de la liste, puis, une fois la nouvelle page
 * affichée, place le focus sur son titre (le bouton cliqué a disparu avec l'ancienne page :
 * sans cela, le focus retombait sur <body>). Titre : celui de la section de la liste, sinon
 * celui de la page.
 */
const paginationLinks = () => ({
    scrollUp() {
        const section = this.$el.closest('section');
        const target = section ?? document.getElementById('contenu') ?? document.body;
        target.scrollIntoView({ block: 'start' });

        const heading = section?.querySelector('h2') ?? document.querySelector('#contenu h1');
        const componentRoot = this.$el.closest('[wire\\:id]');

        if (!heading || !componentRoot) {
            return;
        }

        const stopListening = Livewire.hook('commit', ({ component, succeed }) => {
            if (component.el !== componentRoot) {
                return;
            }

            stopListening();
            succeed(() => requestAnimationFrame(() => focusHeading(heading)));
        });
    },
});

/**
 * Formulaire Livewire dont une soumission refusée par le serveur place le focus sur le premier champ en
 * erreur (`aria-invalid="true"`). Sans cela, le bouton de soumission perdait le focus quand Livewire
 * remplaçait le formulaire : il retombait sur <body> et un clavier devait retabuler depuis le haut de la page.
 * Le crochet n'écoute que la requête de cette soumission, puis s'arrête.
 */
const focusFirstInvalid = () => ({
    watchSubmit() {
        const form = this.$el;
        const componentRoot = form.closest('[wire\\:id]');

        if (!componentRoot) {
            return;
        }

        const stopListening = Livewire.hook('commit', ({ component, succeed }) => {
            if (component.el !== componentRoot) {
                return;
            }

            stopListening();
            succeed(() =>
                requestAnimationFrame(() => {
                    if (form.isConnected) {
                        form.querySelector('[aria-invalid="true"]')?.focus();
                    }
                }),
            );
        });
    },
});

/** Focus sur un titre (rendu focusable par programme seulement, hors de l'ordre de tabulation). */
const focusHeading = (heading) => {
    if (!heading.isConnected) {
        return;
    }

    if (!heading.hasAttribute('tabindex')) {
        heading.setAttribute('tabindex', '-1');
    }

    heading.focus({ preventScroll: true });
};

/** Largeur à partir de laquelle la barre latérale est une colonne fixe (lg de Tailwind). */
const DESKTOP_QUERY = '(min-width: 64rem)';
// Pointeur principal « grossier » (doigt) : Entrée y fait un retour à la ligne dans la saisie du chat.
const TOUCH_QUERY = '(pointer: coarse)';

/** Nombre d'images pendant lesquelles on réessaie de placer le focus dans le panneau ouvert. */
const FOCUS_RETRIES = 10;

/** Durée de vie du cookie `sidebar` : un an. */
const SIDEBAR_COOKIE_MAX_AGE = 60 * 60 * 24 * 365;

/**
 * Barre latérale (layout des pages connectées).
 * Ordinateur : repliable en rail d'icônes ; le choix est gardé dans le cookie `sidebar`
 * (1 = repliée), lu par le serveur pour rendre la page directement dans le bon état.
 * Téléphone et tablette : panneau ouvert par le bouton « Menu », par-dessus la page.
 */
const sidebar = (initiallyCollapsed = false) => ({
    collapsed: initiallyCollapsed,
    mobileOpen: false,

    get collapsedState() {
        return this.collapsed ? 'true' : 'false';
    },

    get mobileOpenState() {
        return this.mobileOpen ? 'true' : 'false';
    },

    get toggleLabel() {
        return this.collapsed ? 'Agrandir le menu' : 'Réduire le menu';
    },

    toggleCollapsed() {
        this.collapsed = !this.collapsed;

        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `sidebar=${this.collapsed ? 1 : 0}; path=/; max-age=${SIDEBAR_COOKIE_MAX_AGE}; SameSite=Lax${secure}`;
    },

    /**
     * Ouvre le panneau et met le focus sur son premier lien. Le panneau est invisible tant
     * qu'il est fermé : à la première ouverture le navigateur peut refuser le focus avant
     * d'avoir rendu le panneau visible, on réessaie donc quelques images plus tard.
     */
    openMobile() {
        this.mobileOpen = true;

        this.$nextTick(() => this.focusFirstLink(FOCUS_RETRIES));
    },

    focusFirstLink(retriesLeft) {
        const panel = this.$refs.panel;
        const firstLink = panel.querySelector('nav a[href]');

        if (firstLink) {
            firstLink.focus();
        }

        if (retriesLeft > 0 && this.mobileOpen && !panel.contains(document.activeElement)) {
            window.requestAnimationFrame(() => this.focusFirstLink(retriesLeft - 1));
        }
    },

    /** Ferme le panneau et rend le focus au bouton « Menu » (seulement s'il était ouvert). */
    closeMobile() {
        const wasOpen = this.mobileOpen;

        this.mobileOpen = false;

        if (wasOpen) {
            this.$nextTick(() => this.$refs.menuButton.focus());
        }
    },

    /** Passage en largeur ordinateur avec le panneau ouvert : on le referme (et libère le focus). */
    closeMobileOnDesktop() {
        if (window.matchMedia(DESKTOP_QUERY).matches) {
            this.mobileOpen = false;
        }
    },
});

/** Choix possibles (App\Enums\Theme) et leur nom affiché. */
const THEME_LABELS = { light: 'Clair', dark: 'Sombre', system: 'Système' };

const DARK_SCHEME_QUERY = '(prefers-color-scheme: dark)';

/**
 * Applique un thème sans rechargement : data-theme-preference garde le choix, data-theme
 * le thème réellement affiché (lu par resources/css/app.css). Même calcul que le script
 * en ligne de <x-theme-script> pour le mode Système.
 */
const applyTheme = (preference) => {
    const root = document.documentElement;
    const prefersDark = window.matchMedia(DARK_SCHEME_QUERY).matches;

    root.dataset.themePreference = preference;
    root.dataset.theme = preference === 'system' ? (prefersDark ? 'dark' : 'light') : preference;
};

/** Mode Système : le site suit en direct un changement du réglage de l'appareil. */
window.matchMedia(DARK_SCHEME_QUERY).addEventListener('change', () => {
    if (document.documentElement.dataset.themePreference === 'system') {
        applyTheme('system');
    }
});

const THEME_NOT_SAVED_MESSAGE = 'Thème appliqué, mais votre choix n’a pas pu être enregistré. Réessayez plus tard.';

/** Même durée que App\Support\ThemePreference::COOKIE_MINUTES (un an). */
const THEME_COOKIE_MAX_AGE = 60 * 60 * 24 * 365;

/**
 * Sélecteur autonome des pages d'erreur (<x-theme-picker standalone>) : Alpine n'y est pas
 * chargé, et une page 500 ou 503 peut n'avoir ni base ni session. Le choix est appliqué et
 * gardé dans le cookie `theme` (lu par le serveur au prochain affichage) ; si la page a une
 * session (jeton CSRF), il est aussi enregistré dans le compte, sans attendre la réponse.
 */
document.addEventListener('submit', (event) => {
    const form = event.target;
    const value = event.submitter?.value;

    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-standalone-theme-picker') || !Object.hasOwn(THEME_LABELS, value)) {
        return;
    }

    event.preventDefault();
    applyTheme(value);

    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `theme=${value}; path=/; max-age=${THEME_COOKIE_MAX_AGE}; SameSite=Lax${secure}`;

    form.querySelectorAll('button[name="theme"]').forEach((button) => {
        button.setAttribute('aria-pressed', button.value === value ? 'true' : 'false');
    });

    if (form.querySelector('input[name="_token"]')?.value) {
        const status = form.querySelector('[data-theme-status]');
        const showFailure = () => {
            if (status) {
                status.textContent = THEME_NOT_SAVED_MESSAGE;
            }
        };

        if (status) {
            status.textContent = '';
        }

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form, event.submitter),
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((response) => {
                if (!response.ok) {
                    showFailure();
                }
            })
            .catch(showFailure);
    }
});

/**
 * Sélecteur du thème (<x-theme-picker>) : applique le choix tout de suite, prévient les
 * autres sélecteurs de la page (`theme-changed`), puis l'enregistre en arrière-plan
 * (POST /theme, avec le jeton CSRF du formulaire). Si l'enregistrement échoue, le thème
 * reste appliqué pour cette page et un message le dit.
 */
const themePicker = (initial) => ({
    preference: initial,
    saveFailed: false,

    pressed(value) {
        return this.preference === value ? 'true' : 'false';
    },

    get statusMessage() {
        return this.saveFailed ? THEME_NOT_SAVED_MESSAGE : '';
    },

    sync(event) {
        this.preference = event.detail.preference;
    },

    async choose(event) {
        const form = event.target;
        const button = event.submitter;
        const value = button?.value;

        if (!Object.hasOwn(THEME_LABELS, value)) {
            return;
        }

        applyTheme(value);
        window.dispatchEvent(new CustomEvent('theme-changed', { detail: { preference: value } }));
        this.saveFailed = false;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form, button),
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            this.saveFailed = !response.ok;
        } catch {
            this.saveFailed = true;
        }
    },
});

/**
 * Bouton du thème de la barre latérale : ouvre le menu (<x-theme-picker variant="list">)
 * et place le focus sur le choix en cours ; Échap le referme et rend le focus au bouton.
 */
const themeMenu = (initial) => ({
    open: false,
    preference: initial,

    get expandedState() {
        return this.open ? 'true' : 'false';
    },

    get currentLabel() {
        return THEME_LABELS[this.preference] ?? '';
    },

    is(value) {
        return this.preference === value;
    },

    sync(event) {
        this.preference = event.detail.preference;
    },

    toggle() {
        if (this.open) {
            this.close();

            return;
        }

        this.open = true;
        this.$nextTick(() => this.$root.querySelector('#theme-menu [aria-pressed="true"]')?.focus());
    },

    close() {
        this.open = false;
    },

    /** Le focus part ailleurs au clavier : le menu se ferme, sinon il resterait ouvert et Échap sans effet. */
    closeOnFocusLeave(event) {
        const next = event.relatedTarget;

        if (next && !this.$root.contains(next)) {
            this.open = false;
        }
    },

    /** Menu ouvert : Échap ne remonte pas jusqu'à la barre latérale, qui se fermerait aussi sur mobile. */
    escape(event) {
        if (!this.open) {
            return;
        }

        event.stopPropagation();
        this.open = false;
        this.$refs.button.focus();
    },
});

/**
 * Titre de l'onglet après une modification (événement Livewire `page-title-updated`) :
 * « <titre> — <nom de l'application> », comme le rend le layout. document.title
 * n'interprète pas le HTML : aucun risque XSS avec le titre saisi.
 */
window.addEventListener('page-title-updated', (event) => {
    const appName = document.querySelector('meta[name="application-name"]')?.content ?? '';
    const title = String(event.detail?.title ?? '');

    document.title = appName === '' ? title : `${title} — ${appName}`;
});

/**
 * Message de problème de connexion (composant `x-connection-alert`, présent dans les deux
 * layouts). Il est affiché par l'événement `connection-problem` et retiré dès qu'une requête
 * Livewire réussit (`connection-recovered`). Le texte est fixé ici : jamais de détail technique.
 */
const connectionAlert = () => ({
    message: '',

    show(event) {
        this.message = String(event.detail?.message ?? '');
    },

    hide() {
        this.message = '';
    },

    get visible() {
        return this.message !== '';
    },
});

const CONNECTION_MESSAGES = {
    offline: 'Connexion perdue. Vérifiez votre réseau, puis réessayez.',
    timeout: 'Le serveur met trop de temps à répondre. Réessayez dans un instant.',
    expired: 'Votre session a expiré. Rechargez la page, puis réessayez.',
    tooMany: 'Trop de demandes en peu de temps. Patientez un instant, puis réessayez.',
    server: 'Une erreur est survenue. Réessayez dans un instant.',
};

/** Au-delà, une requête Livewire est abandonnée. La page du chat a son propre délai, plus long. */
// Le chat garde sa requête ouverte pendant toute la réponse : attente dans la file (90 s au plus), puis le modèle (150 s au plus par défaut, docs/ai.md § 20).
const REQUEST_TIMEOUT_MS = 180000;
const CHAT_REQUEST_TIMEOUT_MS = 450000;

/**
 * `wire:loading.attr="disabled"` restaure l'attribut tel qu'il était à l'envoi : sur un succès, le
 * rendu du serveur remplace le bouton et masque le défaut, mais après un échec il n'y a aucun rendu
 * et le bouton resterait désactivé. On remet donc à zéro, une fois Livewire passé, ce que
 * `wire:loading` a pu laisser derrière lui (attribut `disabled`, classe d'atténuation).
 */
const releaseLoadingState = () => {
    document.querySelectorAll('[wire\\:loading\\.attr="disabled"]').forEach((element) => {
        element.removeAttribute('disabled');
    });

    document.querySelectorAll('[wire\\:loading\\.class]').forEach((element) => {
        element.classList.remove(...element.getAttribute('wire:loading.class').split(' ').filter(Boolean));
    });
};

const announceConnectionProblem = (key) => {
    setTimeout(releaseLoadingState, 0);
    window.dispatchEvent(new CustomEvent('connection-problem', { detail: { message: CONNECTION_MESSAGES[key] } }));
};

/**
 * Gestionnaire global des échecs de requêtes Livewire : réseau coupé, délai dépassé, erreur
 * du serveur. Il remplace les boîtes de dialogue en anglais de Livewire (`confirm()` de
 * session expirée, fenêtre HTML d'erreur) par un message français, et garantit que les boutons
 * désactivés pendant l'envoi (`wire:loading`) redeviennent actifs.
 */
document.addEventListener('livewire:init', () => {
    Livewire.interceptRequest(({ request, onSuccess, onFailure, onError, onCancel, onFinish }) => {
        let timedOut = false;
        const timer = setTimeout(() => {
            timedOut = true;
            request.cancel();
        }, document.querySelector('[data-stop-url]') !== null ? CHAT_REQUEST_TIMEOUT_MS : REQUEST_TIMEOUT_MS);
        const stopTimer = () => clearTimeout(timer);

        onSuccess(() => {
            stopTimer();
            window.dispatchEvent(new CustomEvent('connection-recovered'));
        });

        onFailure(() => {
            stopTimer();
            announceConnectionProblem('offline');
        });

        onCancel(() => {
            stopTimer();

            if (timedOut) {
                announceConnectionProblem('timeout');
            }
        });

        onError(({ response, preventDefault }) => {
            stopTimer();
            preventDefault();

            if (response.status === 419) {
                announceConnectionProblem('expired');
            } else if (response.status === 429) {
                announceConnectionProblem('tooMany');
            } else {
                announceConnectionProblem('server');
            }
        });

        onFinish(stopTimer);
    });
});

/**
 * Page du chat (docs/ai.md § 20) : défilement, saisie et verrou d'envoi.
 *
 * - Défilement : la page suit le bas du fil tant que l'utilisateur est près du bas ; s'il remonte lire
 *   un ancien message, elle ne bouge plus et un bouton propose de revenir aux derniers messages.
 * - Saisie : Entrée envoie, Maj+Entrée fait un retour à la ligne (la saisie en cours de composition,
 *   IME, n'envoie rien) ; la hauteur suit le texte en CSS (`.chat-input` recopie le texte, aucun style en
 *   ligne) ; le compteur n'apparaît que près de la longueur maximale (lue dans `data-max-characters`).
 * - Verrou : le bouton est désactivé tant que la question est vide ou qu'un envoi est en cours, et un
 *   second envoi est ignoré (le serveur refuse aussi une question lancée pendant une autre).
 */
const chatPage = () => ({
    value: '',
    sending: false,
    pendingQuestion: '',
    token: '',
    stopping: false,
    stopUrl: '',
    csrf: '',
    following: true,
    conversationsOpen: false,
    conversationsOpener: null,
    leaveHref: '',
    olderLoading: false,
    olderStatus: '',
    olderOneMessage: '',
    olderManyMessage: '',
    maxCharacters: 2000,
    nearLimitMessage: '',
    overLimitMessage: '',
    errorDismissed: false,
    observer: null,

    init() {
        const data = this.$el.dataset;

        this.maxCharacters = Number(data.maxCharacters) || this.maxCharacters;
        this.nearLimitMessage = data.nearLimitMessage || '';
        this.overLimitMessage = data.overLimitMessage || '';
        this.stopUrl = data.stopUrl || '';
        this.csrf = data.csrf || '';
        this.olderOneMessage = data.olderOne || '';
        this.olderManyMessage = data.olderMany || '';
        this.value = this.$refs.input ? this.$refs.input.value : '';

        // Une conversation existante s'ouvre sur son dernier message.
        if (data.hasMessages === 'true') {
            this.scrollToBottom();
        }

        // Tout ajout au fil (message, texte reçu en direct) suit le bas si l'on y est.
        this.observer = new MutationObserver(() => this.followLatest());
        this.observer.observe(this.$refs.log, { childList: true, subtree: true, characterData: true });
        // La réponse en direct (étapes, texte reçu mot par mot) fait aussi défiler la page quand on suit le bas.
        this.observer.observe(this.$refs.live, { childList: true, subtree: true, characterData: true });
    },

    destroy() {
        this.observer?.disconnect();
    },

    // --- Défilement -------------------------------------------------------------------------

    distanceFromBottom() {
        const root = document.documentElement;

        return root.scrollHeight - (window.scrollY + window.innerHeight);
    },

    updateFollowing() {
        this.following = this.distanceFromBottom() < 80;
    },

    followLatest() {
        if (this.following) {
            this.scrollToBottom();
        }
    },

    scrollToBottom() {
        // Sans animation : un défilement animé déclenche des événements `scroll` en route, qui feraient
        // croire que l'utilisateur est remonté (le suivi du bas s'arrêterait en plein mouvement).
        window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'auto' });
    },

    jumpToLatest() {
        this.following = true;
        this.scrollToBottom();
    },

    /**
     * Clic sur une citation `[n]` d'une réponse : la source visée défile au centre, prend le focus et est
     * mise en évidence quelques secondes. Sans JavaScript, l'ancre du lien fait déjà défiler la page.
     */
    goToSource(event) {
        const target = document.getElementById(event.currentTarget.dataset.target || '');

        if (!target) {
            return;
        }

        event.preventDefault();
        // On quitte le bas du fil : le suivi automatique ne doit pas ramener la page en bas.
        this.following = false;
        target.scrollIntoView({ block: 'center', behavior: 'auto' });
        target.focus({ preventScroll: true });
        target.dataset.highlighted = 'true';
        window.setTimeout(() => {
            delete target.dataset.highlighted;
        }, 2500);
    },

    // --- Saisie -----------------------------------------------------------------------------

    onInput() {
        this.value = this.$refs.input.value;
        // Le refus affiché concernait le texte d'avant : dès que la saisie change, il disparaît (le serveur en
        // redonnera un au prochain envoi si besoin).
        this.errorDismissed = true;
    },

    // Lien d'évitement « Aller à la zone de saisie » : sans zone (aucun document prêt), le lien #question ne fait rien.
    focusInput(event) {
        const input = this.$refs.input;

        if (input) {
            event.preventDefault();
            input.focus();
        }
    },

    get errorVisible() {
        return !this.errorDismissed;
    },

    get invalidState() {
        return this.errorDismissed ? false : 'true';
    },

    // Écran tactile (pointeur principal « grossier ») : Entrée fait un retour à la ligne, l'envoi passe par le
    // bouton, comme dans les messageries. Sur ordinateur, Entrée envoie ; Maj+Entrée fait un retour à la ligne.
    onEnter(event) {
        if (event.shiftKey || event.isComposing || event.keyCode === 229 || window.matchMedia(TOUCH_QUERY).matches) {
            return;
        }

        event.preventDefault();
        this.submit();
    },

    useExample(event) {
        this.$refs.input.value = event.currentTarget.dataset.question || '';
        // `input` informe wire:model ; l'exemple n'est jamais envoyé sans que l'utilisateur le décide.
        this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.$refs.input.focus();
    },

    get length() {
        return Array.from(this.value).length;
    },

    get mirror() {
        // Texte recopié par `.chat-input` pour que la zone grandisse avec lui (un saut de ligne final compte).
        return this.value + ' ';
    },

    get isEmpty() {
        return this.value.trim() === '';
    },

    get blocked() {
        return this.sending || this.isEmpty;
    },

    get loadingState() {
        return this.sending ? 'true' : false;
    },

    get overLimit() {
        return this.length > this.maxCharacters;
    },

    get showCounter() {
        return this.length >= this.maxCharacters * 0.85;
    },

    get counterText() {
        const format = (number) => number.toLocaleString('fr-FR');

        return format(this.length) + ' / ' + format(this.maxCharacters);
    },

    get limitStatus() {
        if (this.overLimit) {
            return this.overLimitMessage;
        }

        return this.showCounter ? this.nearLimitMessage : '';
    },

    async submit() {
        if (this.blocked) {
            return;
        }

        // La zone de saisie est gardée AVANT l'attente (voir `finish()`).
        const input = this.$refs.input;

        this.begin(this.value);

        try {
            await this.$wire.send(this.token);
        } finally {
            this.finish(input);
        }
    },

    // --- Réponse en direct (docs/ai.md § 20) ------------------------------------------------------

    // Jeton propre à chaque envoi : « Arrêter » vise CETTE réponse, jamais la suivante ni celle d'un autre onglet.
    newToken() {
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);

        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    },

    begin(question) {
        // L'erreur d'avant reste masquée pendant toute la réponse (le bloc du serveur n'est remplacé qu'à la fin) ;
        // `finish()` la rend visible si le serveur en a écrit une nouvelle.
        this.errorDismissed = true;
        this.token = this.newToken();
        this.stopping = false;
        this.sending = true;
        this.pendingQuestion = question;
        this.following = true;
        // Les étapes et le texte de la réponse précédente ne doivent pas réapparaître.
        this.$refs.progress.replaceChildren();
        this.$refs.answer.replaceChildren();
        // La question et la réponse en direct apparaissent sous le fil (x-show) : on les amène à l'écran.
        this.$nextTick(() => this.scrollToBottom());
    },

    // `input` est la zone de saisie lue avant l'attente : après un `await`, `$refs` n'est plus fiable.
    finish(input) {
        this.errorDismissed = false;
        this.sending = false;
        this.stopping = false;
        this.pendingQuestion = '';
        this.syncFromInput(input);
        input?.focus();
    },

    // « Réessayer » : le serveur relit la question dans la conversation ; seul l'identifiant du message part.
    async retry(event) {
        const messageId = Number(event.currentTarget.dataset.messageId);

        if (this.sending || !Number.isInteger(messageId)) {
            return;
        }

        const input = this.$refs.input;

        this.begin('');

        try {
            await this.$wire.retry(messageId, this.token);
        } finally {
            this.finish(input);
        }
    },

    // « Arrêter » : requête à part (la requête Livewire qui diffuse la réponse reste ouverte jusqu'à la fin).
    // Le serveur arrête la réponse dès qu'il lit le drapeau ; le texte déjà reçu reste affiché.
    async stop() {
        if (!this.sending || this.stopping || this.token === '') {
            return;
        }

        this.stopping = true;

        try {
            const response = await fetch(this.stopUrl, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ token: this.token }),
            });

            if (!response.ok) {
                this.stopping = false;
            }
        } catch (error) {
            this.stopping = false;
        }
    },

    // Échap arrête la réponse, sauf quand il ferme autre chose (fenêtre de confirmation, tiroir ou liste des conversations).
    onEscape(event) {
        if (event?.target?.closest?.('[role="dialog"]')) {
            return;
        }

        // Le panneau des conversations garde Échap seulement quand c'est un tiroir ouvert (mobile).
        if (this.conversationsOpen && event?.target?.closest?.('[data-keeps-escape]')) {
            return;
        }

        if (this.sending) {
            this.stop();
        }
    },

    // --- Historique des conversations (docs/ai.md § 24) -------------------------------------------

    get conversationsOpenState() {
        return this.conversationsOpen ? 'true' : 'false';
    },

    // Tiroir de la liste (mobile). Le focus va au bouton « Fermer » (le panneau est invisible tant qu'il est fermé :
    // on réessaie quelques images), puis revient au bouton qui l'a ouvert. `$refs` est évité ici : ces méthodes
    // sont aussi appelées depuis la liste, dont les références sont celles de son propre contrôleur.
    openConversations() {
        this.conversationsOpener = document.activeElement;
        this.conversationsOpen = true;
        this.$nextTick(() => this.focusConversationsPanel(FOCUS_RETRIES));
    },

    focusConversationsPanel(retriesLeft) {
        const panel = document.getElementById('conversation-list');
        panel?.querySelector('button, a[href]')?.focus();

        if (retriesLeft > 0 && this.conversationsOpen && panel && !panel.contains(document.activeElement)) {
            window.requestAnimationFrame(() => this.focusConversationsPanel(retriesLeft - 1));
        }
    },

    closeConversations() {
        const wasOpen = this.conversationsOpen;

        this.conversationsOpen = false;

        if (wasOpen) {
            this.$nextTick(() => this.conversationsOpener?.focus?.());
        }
    },

    closeConversationsOnDesktop() {
        if (window.matchMedia(DESKTOP_QUERY).matches) {
            this.conversationsOpen = false;
        }
    },

    // Pendant une réponse, quitter la page (autre conversation, nouvelle conversation) demande confirmation :
    // la réponse sera arrêtée, son texte déjà écrit gardé. Un clic avec Ctrl, Cmd ou Maj (nouvel onglet) passe.
    interceptLeave(event) {
        if (!this.sending || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target?.closest?.('a[data-leave-link]');

        if (!link) {
            return;
        }

        const url = new URL(link.href, window.location.href);

        if (url.origin !== window.location.origin) {
            return;
        }

        event.preventDefault();
        this.leaveHref = url.href;
        this.$dispatch('leave-requested');
    },

    // « Afficher les messages précédents » : la page garde la position de lecture. Le premier message visible
    // sert de repère : sa distance au haut de la fenêtre est rétablie après l'ajout (aucune correction si le
    // navigateur l'a déjà faite lui-même).
    async loadOlder() {
        if (this.olderLoading || this.sending) {
            return;
        }

        this.olderLoading = true;
        this.following = false;

        const anchor = this.firstVisibleMessage();
        const anchorId = anchor?.dataset.messageItem ?? '';
        const anchorTop = anchor ? anchor.getBoundingClientRect().top : 0;
        const heightBefore = document.documentElement.scrollHeight;

        try {
            const count = Number(await this.$wire.loadOlder());

            await this.$nextTick();
            await new Promise((resolve) => window.requestAnimationFrame(resolve));

            const same = anchorId !== '' ? document.querySelector(`[data-message-item="${CSS.escape(anchorId)}"]`) : null;

            if (same) {
                window.scrollBy(0, same.getBoundingClientRect().top - anchorTop);
            } else {
                window.scrollBy(0, document.documentElement.scrollHeight - heightBefore);
            }

            this.announceOlder(count);

            // Plus rien à charger : le bouton a disparu, le focus passe au premier message.
            if (!document.querySelector('[data-load-older]')) {
                document.querySelector('[data-message-item]')?.focus({ preventScroll: true });
            }
        } finally {
            this.olderLoading = false;
            this.updateFollowing();
        }
    },

    firstVisibleMessage() {
        return Array.from(document.querySelectorAll('[data-message-item]')).find((item) => item.getBoundingClientRect().bottom > 0) ?? null;
    },

    announceOlder(count) {
        const template = count === 1 ? this.olderOneMessage : this.olderManyMessage;

        this.olderStatus = '';
        this.$nextTick(() => {
            this.olderStatus = count > 0 ? template.replace(':count', String(count)) : '';
        });
    },

    syncFromInput(input) {
        // Le serveur vide la zone après une réponse ; en cas d'erreur, le texte reste.
        this.value = input ? input.value : '';
    },

    // La première question crée la conversation : son adresse remplace celle de l'accueil, sans recharger.
    openConversation(event) {
        const url = new URL(event.detail.url, window.location.href);

        if (url.origin === window.location.origin) {
            window.history.replaceState(window.history.state, '', url.pathname);
        }
    },
});

/**
 * Liste des conversations (docs/ai.md § 24) : annonces pour les lecteurs d'écran et « Afficher plus ». L'état du
 * tiroir (mobile) est celui de `chatPage`, qui entoure la liste. Les textes passent par des attributs data-*.
 */
const conversationList = () => ({
    announcement: '',
    renamedMessage: '',
    deletedMessage: '',
    moreMessage: '',
    loadingMore: false,

    init() {
        const data = this.$el.dataset;

        this.renamedMessage = data.renamed || '';
        this.deletedMessage = data.deleted || '';
        this.moreMessage = data.more || '';
    },

    // Vidé puis rempli : deux annonces identiques de suite sont relues.
    announce(text) {
        this.announcement = '';
        this.$nextTick(() => {
            this.announcement = text;
        });
    },

    async showMore() {
        if (this.loadingMore) {
            return;
        }

        // La racine de la liste est gardée AVANT l'attente : après la réponse de Livewire, la liste est redessinée et
        // `$root` n'est plus fiable (comme toute référence Alpine après un `await`).
        const root = this.$root;
        const before = root.querySelectorAll('[data-conversation-row]').length;

        this.loadingMore = true;

        try {
            await this.$wire.showMore();
            // Le bouton désactivé pendant la requête perd le focus : il passe à la première ligne ajoutée,
            // dès que Livewire l'a mise dans la page (quelques images).
            this.focusRow(root, before, FOCUS_RETRIES * 6);
            this.announce(this.moreMessage);
        } finally {
            this.loadingMore = false;
        }
    },

    focusRow(root, index, retriesLeft) {
        // Si Livewire a remplacé la racine gardée, on repart de la liste actuelle de la page.
        const scope = root.isConnected ? root : document.getElementById('conversation-list');
        const link = scope?.querySelectorAll('[data-conversation-row]')[index]?.querySelector('a');

        if (link) {
            link.focus();

            return;
        }

        if (retriesLeft > 0) {
            window.requestAnimationFrame(() => this.focusRow(root, index, retriesLeft - 1));
        }
    },
});

/**
 * Une ligne de la liste : renommage sur place (Entrée valide, Échap annule, le serveur rend le message d'erreur
 * éventuel) et demande de suppression (la fenêtre de confirmation est unique, dans `conversationDeleteDialog`).
 * Le titre est relu dans le texte déjà échappé par Blade, jamais dans un attribut.
 */
const conversationRow = () => ({
    editing: false,
    draft: '',
    error: '',
    busy: false,

    get id() {
        return Number(this.$root.dataset.id);
    },

    get invalidState() {
        return this.error !== '' ? 'true' : 'false';
    },

    get currentTitle() {
        const title = this.$refs.title;

        return title.dataset.untitled === 'true' ? '' : title.textContent.trim();
    },

    startRename() {
        this.draft = this.currentTitle;
        this.error = '';
        this.editing = true;
        this.$nextTick(() => {
            this.$refs.input.focus();
            this.$refs.input.select();
        });
    },

    cancel() {
        this.editing = false;
        this.error = '';
        this.$nextTick(() => this.$refs.renameButton.focus());
    },

    async save() {
        if (this.busy) {
            return;
        }

        if (this.draft.trim() === this.currentTitle && this.currentTitle !== '') {
            this.cancel();

            return;
        }

        this.busy = true;

        // Éléments, identifiant et brouillon lus AVANT l'attente : après un `await`, `$refs` et `$root` ne sont plus fiables.
        const { link, input } = this.$refs;
        const id = this.id;
        const draft = this.draft;

        try {
            const message = await this.$wire.rename(id, draft);

            if (message === '') {
                this.editing = false;
                this.error = '';
                this.announce(this.renamedMessage);
                // La ligne remonte en tête de la liste (dernière activité) : on la retrouve par son identifiant.
                this.$nextTick(() => (document.querySelector(`[data-conversation-row][data-id="${id}"] a`) ?? link).focus());
            } else {
                this.error = message;
                this.$nextTick(() => input.focus());
            }
        } finally {
            this.busy = false;
        }
    },

    askDelete() {
        const title = this.$refs.title.textContent.trim();

        this.$dispatch('conversation-delete-requested', { id: this.id, title });
    },
});

/**
 * Fenêtre unique de suppression d'une conversation. Le serveur rend '' si c'est fait, sinon le message à
 * afficher dans la fenêtre (réponse en cours, trop d'actions). La ligne disparaît : le focus passe au titre
 * de la liste, le navigateur ne pouvant pas le rendre à un bouton supprimé.
 */
const conversationDeleteDialog = () => ({
    ...confirmDialog(),
    conversationId: 0,
    conversationTitle: '',
    error: '',
    busy: false,

    request(event) {
        this.conversationId = Number(event.detail.id);
        this.conversationTitle = String(event.detail.title);
        this.error = '';
        this.busy = false;
        this.open = true;
    },

    cancel() {
        if (this.busy) {
            return;
        }

        this.open = false;
        this.error = '';
    },

    async confirm() {
        if (this.busy) {
            return;
        }

        this.busy = true;
        this.error = '';

        try {
            const message = await this.$wire.delete(this.conversationId);

            if (message === '') {
                this.open = false;
                this.announce(this.deletedMessage);
                window.requestAnimationFrame(() => document.getElementById('conversation-list-title')?.focus());
            } else {
                this.error = message;
            }
        } finally {
            this.busy = false;
        }
    },
});

/**
 * Fenêtre « Quitter cette conversation ? » : demandée par `chatPage.interceptLeave()` pendant une réponse.
 * Confirmer arrête la réponse (même requête que le bouton « Arrêter »), puis ouvre la page demandée.
 */
const leaveDialog = () => ({
    ...confirmDialog(),
    leaving: false,

    cancel() {
        this.open = false;
        this.leaving = false;
    },

    async leave() {
        if (this.leaving) {
            return;
        }

        this.leaving = true;

        try {
            await this.stop();
            window.location.assign(this.leaveHref);
        } catch (error) {
            this.leaving = false;
            throw error;
        }
    },
});

/**
 * Soldes de la barre latérale après une réponse du chat : le serveur envoie les lignes déjà formatées
 * (événement `balance-updated`, `App\Support\BalanceSummary`). Elles sont écrites avec `textContent`
 * (jamais de HTML) dans chaque zone marquée `data-balance-list` (une ligne = un élément) ou
 * `data-balance-text` (texte lu par les lecteurs d'écran quand la barre est repliée).
 */
window.addEventListener('balance-updated', (event) => {
    const lines = Array.isArray(event.detail?.lines) ? event.detail.lines.map(String) : [];

    document.querySelectorAll('[data-balance-list]').forEach((list) => {
        const elements = lines.map((line) => {
            const element = document.createElement(list.dataset.balanceTag || 'p');

            element.className = list.dataset.balanceClass || '';
            element.textContent = line;

            return element;
        });

        list.replaceChildren(...elements);
    });

    document.querySelectorAll('[data-balance-text]').forEach((text) => {
        text.textContent = lines.length > 0 ? ', ' + lines.join(', ') : '';
    });
});

document.addEventListener('alpine:init', () => {
    Alpine.data('sidebar', sidebar);
    Alpine.data('themePicker', themePicker);
    Alpine.data('themeMenu', themeMenu);
    Alpine.data('paginationLinks', paginationLinks);
    Alpine.data('focusFirstInvalid', focusFirstInvalid);
    Alpine.data('passwordFields', passwordFields);
    Alpine.data('deleteAccount', deleteAccount);
    Alpine.data('adminDeleteAccount', adminDeleteAccount);
    Alpine.data('focusOnShow', focusOnShow);
    Alpine.data('headerName', headerName);
    Alpine.data('userBadge', userBadge);
    Alpine.data('uploadProgress', uploadProgress);
    Alpine.data('fileInput', fileInput);
    Alpine.data('confirmDialog', confirmDialog);
    Alpine.data('copyToken', copyToken);
    Alpine.data('connectionAlert', connectionAlert);
    Alpine.data('chatPage', chatPage);
    Alpine.data('conversationList', conversationList);
    Alpine.data('conversationRow', conversationRow);
    Alpine.data('conversationDeleteDialog', conversationDeleteDialog);
    Alpine.data('leaveDialog', leaveDialog);
    Alpine.data('sourceExcerpt', () => ({
        open: false,
        moreLabel: '',
        lessLabel: '',

        init() {
            this.moreLabel = this.$el.dataset.more || '';
            this.lessLabel = this.$el.dataset.less || '';
        },

        toggle() {
            this.open = !this.open;
        },

        get expanded() {
            return this.open ? 'true' : 'false';
        },

        get label() {
            return this.open ? this.lessLabel : this.moreLabel;
        },
    }));
});
