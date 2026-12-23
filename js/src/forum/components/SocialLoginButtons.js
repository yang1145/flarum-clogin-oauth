import Component from 'flarum/common/Component';
import app from 'flarum/forum/app';

const EXT = 'yang1145-clogin-oauth';

/**
 * The row of social login buttons shown in the login and sign-up modals.
 *
 * Clicking one leaves the SPA and starts the server-side redirect flow, so a
 * plain anchor is all that is needed.
 */
export default class SocialLoginButtons extends Component {
  view() {
    const providers = app.forum.attribute('cloginProviders') || [];

    if (!providers || providers.length === 0) {
      return null;
    }

    const base = (app.forum.attribute('baseUrl') || '').replace(/\/+$/, '');
    const redirect = encodeURIComponent(window.location.pathname + window.location.search);

    return (
      <div className="CloginButtons">
        <div className="CloginButtons-divider">
          <span>{app.translator.trans(`${EXT}.forum.login.or_text`)}</span>
        </div>
        <div className="CloginButtons-list">
          {providers.map((provider) => (
            <a
              className={`Button Button--fullWidth CloginButtons-button CloginButtons-button--${provider.type}`}
              href={`${base}/clogin/login/${provider.type}?redirect=${redirect}`}
              rel="nofollow"
            >
              {provider.label}
            </a>
          ))}
        </div>
      </div>
    );
  }
}
