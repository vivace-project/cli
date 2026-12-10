<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Create;

/**
 * The files "new" writes into a fresh Symfony project, as the installation guide of the admin and its recipe
 * "Users and Login" describe them.
 */
final class Templates
{
    public static function adminConfiguration(CreateOptions $options): string
    {
        $title = str_replace("'", "''", $options->title);

        return <<<YAML
            # The Vivace admin: https://docs.vivace-project.org/admin-bundle/
            vivace_admin:
                title: '{$title}'

                # grants every action to ROLE_SUPER_ADMIN and the others by role, for example
                # ROLE_ADMIN_CATEGORY_LIST to list the objects of the admin "admin.category"
                security:
                    handler: vivace.admin.security.handler.role

                # the menu of the logged-in user with the logout link
                templates:
                    user_block: admin/user_block.html.twig

            YAML;
    }

    public static function adminRoutes(): string
    {
        return <<<'YAML'
            # The fixed routes of the admin (dashboard, search, the routes of its scripts) and the routes it
            # generates from the admin classes. Both imports need the same prefix.
            vivace_admin:
                resource: '@VivaceAdminBundle/Resources/config/routing/vivace_admin.php'
                prefix: /admin

            vivace_admin_routes:
                resource: .
                type: vivace_admin
                prefix: /admin

            YAML;
    }

    public static function security(CreateOptions $options): string
    {
        $user = $options->adminUser;

        return <<<YAML
            security:
                password_hashers:
                    Symfony\\Component\\Security\\Core\\User\\PasswordAuthenticatedUserInterface: 'auto'

                # One user to start with; the hash of its password is in .env.local (VIVACE_ADMIN_PASSWORD_HASH), which
                # is not committed. Replace it with users of your own, as the recipe "Users and Login" of the admin shows:
                # https://docs.vivace-project.org/admin-bundle/stable/cookbook/recipe_admin_login.html
                providers:
                    admin_users:
                        memory:
                            users:
                                {$user}: { password: '%env(VIVACE_ADMIN_PASSWORD_HASH)%', roles: ['ROLE_SUPER_ADMIN'] }

                # ROLE_SUPER_ADMIN may do everything in the admin (the role security handler)
                role_hierarchy:
                    ROLE_ADMIN: [ROLE_USER]
                    ROLE_SUPER_ADMIN: [ROLE_ADMIN]

                firewalls:
                    dev:
                        pattern: ^/(_profiler|_wdt|assets|build)/
                        security: false
                    main:
                        lazy: true
                        provider: admin_users
                        form_login:
                            login_path: admin_login
                            check_path: admin_login
                            default_target_path: vivace_admin_dashboard
                            enable_csrf: true
                        logout:
                            path: admin_logout
                            target: admin_login

                access_control:
                    - { path: ^/admin/login$, roles: PUBLIC_ACCESS }
                    - { path: ^/admin, roles: ROLE_ADMIN }

            when@test:
                security:
                    password_hashers:
                        # the lowest costs: hashing in tests needs no protection and would only take time
                        Symfony\\Component\\Security\\Core\\User\\PasswordAuthenticatedUserInterface:
                            algorithm: auto
                            cost: 4
                            time_cost: 3
                            memory_cost: 10

            YAML;
    }

    public static function loginController(): string
    {
        return <<<'PHP'
            <?php

            namespace App\Controller;

            use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
            use Symfony\Component\HttpFoundation\Response;
            use Symfony\Component\Routing\Attribute\Route;
            use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

            /**
             * The login of the admin. The firewall handles the submitted form and the logout; this controller only
             * renders the form.
             */
            final class AdminLoginController extends AbstractController
            {
                #[Route('/admin/login', name: 'admin_login', methods: ['GET', 'POST'])]
                public function login(AuthenticationUtils $authenticationUtils): Response
                {
                    if (null !== $this->getUser()) {
                        return $this->redirectToRoute('vivace_admin_dashboard');
                    }

                    return $this->render('security/login.html.twig', [
                        'last_username' => $authenticationUtils->getLastUsername(),
                        'error' => $authenticationUtils->getLastAuthenticationError(),
                    ]);
                }

                #[Route('/admin/logout', name: 'admin_logout', methods: ['GET'])]
                public function logout(): never
                {
                    throw new \LogicException('The firewall handles the logout before this method is called.');
                }
            }

            PHP;
    }

    public static function loginTemplate(CreateOptions $options): string
    {
        if ($options->theme) {
            return <<<'TWIG'
                {% extends '@VivaceAdminlteTheme/security/layout.html.twig' %}

                {% block title %}Log in{% endblock %}

                {% block login_content %}
                    <h1 class="login-box-msg h5">Log in</h1>

                    {% if error %}
                        <div class="alert alert-danger" role="alert">{{ error.messageKey|trans(error.messageData, 'security') }}</div>
                    {% endif %}

                    <form method="post" action="{{ path('admin_login') }}">
                        <div class="mb-3">
                            <input type="text" class="form-control" name="_username" value="{{ last_username }}"
                                   placeholder="Username" aria-label="Username" autocomplete="username" required autofocus>
                        </div>
                        <div class="mb-3">
                            <input type="password" class="form-control" name="_password"
                                   placeholder="Password" aria-label="Password" autocomplete="current-password" required>
                        </div>
                        <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">Log in</button>
                        </div>
                    </form>
                {% endblock %}

                TWIG;
        }

        return <<<'TWIG'
            {% extends '@VivaceAdmin/standard_layout.html.twig' %}

            {% block vivace_head_title %}Log in - {{ vivace_config.title }}{% endblock %}

            {% block body_attributes %}class="vivace-bc login-page"{% endblock %}

            {% block vivace_header %}{% endblock %}

            {% block vivace_wrapper %}
                <div class="login-box">
                    <div class="login-logo">
                        <a href="{{ path('vivace_admin_dashboard') }}">{{ vivace_config.title }}</a>
                    </div>
                    <div class="login-box-body">
                        {% if error %}
                            <div class="alert alert-danger">
                                {{ error.messageKey|trans(error.messageData, 'security') }}
                            </div>
                        {% endif %}

                        <form action="{{ path('admin_login') }}" method="post">
                            <div class="form-group has-feedback">
                                <input type="text" class="form-control" name="_username" value="{{ last_username }}"
                                       placeholder="Username" autocomplete="username" required autofocus>
                                <span class="fas fa-user form-control-feedback" aria-hidden="true"></span>
                            </div>
                            <div class="form-group has-feedback">
                                <input type="password" class="form-control" name="_password"
                                       placeholder="Password" autocomplete="current-password" required>
                                <span class="fas fa-lock form-control-feedback" aria-hidden="true"></span>
                            </div>
                            <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
                            <button type="submit" class="btn btn-primary btn-block btn-flat">Log in</button>
                        </form>
                    </div>
                </div>
            {% endblock %}

            TWIG;
    }

    public static function userBlock(CreateOptions $options): string
    {
        // Bootstrap 5 marks the entries of a dropdown with "dropdown-item", Bootstrap 3 of the admin's own layout not
        $class = $options->theme ? ' class="dropdown-item"' : '';

        return <<<TWIG
            <li class="dropdown-header">{{ app.user.userIdentifier }}</li>
            <li>
                <a{$class} href="{{ path('admin_logout') }}">
                    <i class="fas fa-sign-out-alt" aria-hidden="true"></i> Log out
                </a>
            </li>

            TWIG;
    }

    public static function envDefaults(): string
    {
        return <<<'ENV'

            ###> vivace-project/cli ###
            # The password hash of the admin user in config/packages/security.yaml. Set it in .env.local, which is not
            # committed: php bin/console security:hash-password
            VIVACE_ADMIN_PASSWORD_HASH=
            ###< vivace-project/cli ###

            ENV;
    }

    public static function envLocal(string $passwordHash, ?string $databaseUrl): string
    {
        $lines = [
            '# Local settings of this machine, not committed.',
            // single quotes: Symfony's Dotenv takes the "$" of the hash literally
            "VIVACE_ADMIN_PASSWORD_HASH='".$passwordHash."'",
        ];
        if (null !== $databaseUrl) {
            $lines[] = 'DATABASE_URL="'.$databaseUrl.'"';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * config/bundles.php in the format of Symfony Flex.
     *
     * @param array<string, array<string, bool>> $bundles
     */
    public static function bundles(array $bundles): string
    {
        $lines = ['<?php', '', 'return ['];
        foreach ($bundles as $class => $environments) {
            $pairs = [];
            foreach ($environments as $environment => $enabled) {
                $pairs[] = var_export($environment, true).' => '.($enabled ? 'true' : 'false');
            }
            $lines[] = '    '.$class.'::class => ['.implode(', ', $pairs).'],';
        }
        $lines[] = '];';

        return implode("\n", $lines)."\n";
    }
}
