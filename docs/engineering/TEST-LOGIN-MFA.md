# Temporary browser login MFA pause for project testing

This option applies to every browser account in a dedicated test installation.
Use a separate test database. The application environment must be `qa` or
`testing` and the configured hostname must be localhost, a loopback literal
or a reserved `.test` name. Requests must match the configured host.
Production and public hostnames cannot use the pause. Never change a live
installation's environment to enable it.

Run the following local Artisan command once as the application account in
the isolated checkout when project testing starts.

```sh
php artisan nexvary:test-login-mfa start
```

Users sign in again with their own passwords. The application shows a
test warning for sessions that skipped enrollment or a challenge and records
`mfa.test_login_paused` in the audit log. The pause does not enroll users,
change their secrets or recovery codes, mark a second factor as verified,
or change tenant checks, privileged action challenges or API token policy.

When the owner declares project testing complete, record that event once
in the same environment.

```sh
php artisan nexvary:test-login-mfa finish
```

The command prints the UTC deadline. The normal login policy resumes one
calendar month after the declaration, clamped to the last day of the target
month. The countdown does not begin at deployment. Repeating either command
cannot extend the deadline. Open paused sessions must satisfy the restored
challenge or enrollment requirement on their next protected request.
The database stores the window across reboots. No scheduler is required.

To end the pause immediately and clear its record, use the following command.

```sh
php artisan nexvary:test-login-mfa restore
```
