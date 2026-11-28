<?php

/*
 * The sign-in page: a form for the admin password, which goes on to the page that was asked for once it's right. It
 * needs no JavaScript.
 */

namespace App\Views;

use Programster\AbstractView\AbstractView;

final class ViewSignInPage extends AbstractView
{
    private readonly string $m_returnTo;
    private readonly string $m_error;


    /**
     * @param string $returnTo - the path of the page to go to after signing in, already checked to be on this site.
     * @param string $error - what went wrong with the last attempt, or an empty string.
     */
    public function __construct(string $returnTo, string $error)
    {
        $this->m_returnTo = $returnTo;
        $this->m_error = $error;
    }


    protected function renderContent() : void
    {
?>
<form class="panel sign-in" method="post" action="/sign-in">
    <div class="panel-body">
        <div class="sign-in-brand">
            <img src="/favicon.svg" alt="">
            <h1>Gitlab Tools</h1>
        </div>
<?php if ($this->m_error !== "") { ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($this->m_error); ?></div>
<?php } ?>
        <?php # There's only the one user, but a password manager needs a username to save the password under. ?>
        <input
            type="text"
            class="visually-hidden"
            name="username"
            value="admin"
            autocomplete="username"
            tabindex="-1"
            aria-hidden="true"
        >
        <div class="field">
            <label class="label" for="sign-in-password">Admin password</label>
            <input
                type="password"
                class="input"
                id="sign-in-password"
                name="password"
                autocomplete="current-password"
                required
                autofocus
            >
        </div>
        <input type="hidden" name="return" value="<?= htmlspecialchars($this->m_returnTo); ?>">
        <button type="submit" class="btn btn-primary sign-in-button">Sign in</button>
    </div>
</form>
<?php
    }
}
