---
description: "Use the toolbox for small Laravel tasks, such as decrypting a cookie, signing a URL or reading a session, without leaving Nimbus."
---

# Toolbox

Use the toolbox for small Laravel tasks, such as decrypting a cookie, signing a URL or reading a session, without leaving Nimbus.

## Open it

- Click **Toolbox** next to the settings button in the top bar.
- Press `Cmd+E` (`Ctrl+E` on Windows and Linux).
- Run **Open toolbox** in the command palette.

Pick a tool from the list on the left. Each tool is one form and one result. Tools use the app key and config of the current host.

![The toolbox](../../assets/toolbox-dialog.png)

## Tools

### Encryption

Click **Decrypt** or **Encrypt** to process a value with the app key. Fill in a cookie name to check or add the cookie prefix.

### Signed URL

- The **Verify** tab checks the signature of a URL.
- The **Sign** tab creates a signed URL. Pick a named route from the searchable list, enter parameters as JSON such as `{"user": 1}`, and optionally set an expiry in minutes.

### Hash

Enter a value and click **Make** to create a hash. Fill in the hash field and the button becomes **Check**, which tests the value against that hash.

### Tokens

Click **Decode JWT** to read a JWT without verifying its signature. Click **Find Sanctum token** to look up a token by its plain text value. The Sanctum lookup needs `laravel/sanctum`.

### Session

Click **Read session** to show the stored session for a session ID or an encrypted session cookie, including flash data and the CSRF token.

## Related pages

- [Authentication](/guide/send-requests/authentication)
- [Command palette and themes](/guide/organize-and-share/command-palette-and-themes)
