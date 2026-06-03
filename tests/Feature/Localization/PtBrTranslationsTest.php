<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PtBrTranslationsTest extends TestCase
{
    #[Test]
    public function the_audit_added_keys_resolve_in_portuguese(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('Alterar senha', __('Change password'));
        $this->assertSame('Senha atual', __('Current password'));
        $this->assertSame('Entrar com a Apple', __('Sign in with Apple'));
        $this->assertSame('Registrar refeição', __('Log meal'));
        $this->assertSame('Sessão encerrada.', __('Logged out.'));
        $this->assertSame('ou', __('or'));
    }

    #[Test]
    public function framework_auth_messages_resolve_from_the_php_lang_file_not_the_json(): void
    {
        // auth.failed is a dotted PHP-array key (lang/pt_BR/auth.php), deliberately NOT in the JSON.
        app()->setLocale('pt_BR');

        $this->assertSame('Essas credenciais não correspondem aos nossos registros.', __('auth.failed'));
    }
}
