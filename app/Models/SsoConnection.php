<?php

namespace App\Models;

use App\Enums\SocialProvider;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SsoConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's OpenID Connect identity provider, such as Keycloak, Microsoft Entra ID or Okta.
 */
#[Fillable(['is_enabled', 'label', 'issuer', 'client_id', 'client_secret'])]
#[Hidden(['client_secret'])]
class SsoConnection extends Model
{
    /** @use HasFactory<SsoConnectionFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * The provider name used for SSO identities in the social accounts table.
     */
    public const string Provider = SocialProvider::Sso->value;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'client_secret' => 'encrypted',
        ];
    }

    /**
     * Get the issuer URL without a trailing slash, as identity providers publish it.
     */
    public function normalizedIssuer(): string
    {
        return rtrim($this->issuer, '/');
    }

    /**
     * Get the text of the sign-in button.
     */
    public function buttonLabel(): string
    {
        return filled($this->label) ? $this->label : __('Single sign-on');
    }
}
