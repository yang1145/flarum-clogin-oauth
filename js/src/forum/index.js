import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import SocialLoginButtons from './components/SocialLoginButtons';
import LinkedAccounts from './components/LinkedAccounts';

const EXT = 'yang1145-clogin-oauth';

app.initializers.add(EXT, () => {
  const providers = () => app.forum.attribute('cloginProviders') || [];

  // Binding an account is a full-page round trip, so the result arrives as a
  // query flag on the page the visitor is sent back to.
  const linked = new URLSearchParams(window.location.search).get('clogin_link');

  if (linked) {
    const params = new URLSearchParams(window.location.search);
    params.delete('clogin_link');
    const search = params.toString();

    window.history.replaceState(
      {},
      '',
      window.location.pathname + (search ? `?${search}` : '') + window.location.hash
    );

    app.alerts.show(
      { type: 'success' },
      app.translator.trans(
        linked === 'already' ? `${EXT}.forum.accounts.already_linked_message` : `${EXT}.forum.accounts.linked_message`
      )
    );
  }

  // The login and sign-up modals are lazy-loaded chunks in Flarum 2.x, so their
  // prototypes can only be extended once the module has been fetched.
  import('flarum/forum/components/LogInModal').then(({ default: LogInModal }) => {
    extend(LogInModal.prototype, 'fields', function (items) {
      if (providers().length > 0) {
        items.add('clogin', <SocialLoginButtons />, -20);
      }
    });
  });

  import('flarum/forum/components/SignUpModal').then(({ default: SignUpModal }) => {
    extend(SignUpModal.prototype, 'fields', function (items) {
      if (providers().length > 0) {
        items.add('clogin', <SocialLoginButtons />, -20);
      }
    });
  });

  // SettingsPage lives in a lazy chunk as well, so it is resolved the same way.
  import('flarum/forum/components/SettingsPage').then(({ default: SettingsPage }) => {
    extend(SettingsPage.prototype, 'accountItems', function (items) {
      items.add('clogin', <LinkedAccounts />, 10);
    });
  });
});
