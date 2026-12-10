<h1>Login</h1>
<form method="POST" action="/login">
    <?= Csrf::field() ?>
    <input name="username">
    <input name="password" type="password">
    <button>Log in</button>
</form>