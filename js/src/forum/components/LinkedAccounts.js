import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import app from 'flarum/forum/app';

const EXT = 'yang1145-clogin-oauth';

/**
 * The "third-party accounts" card on the account settings page.
 *
 * The list of linked identities is fetched from the extension's own endpoint,
 * so the data does not have to be baked into the JSON:API user payload.
 */
export default class LinkedAccounts extends Component {
  oninit(vnode) {
    super.oninit(vnode);

    this.providers = [];
    this.loading = true;
    this.busy = null;

    this.load();
  }

  view() {
    // Nothing to configure, nothing to show.
    if (!this.loading && this.providers.length === 0) {
      return null;
    }

    return (
      <div className="CloginAccounts">
        <h3 className="CloginAccounts-heading">{app.translator.trans(`${EXT}.forum.accounts.heading`)}</h3>
        <p className="CloginAccounts-help helpText">{app.translator.trans(`${EXT}.forum.accounts.help`)}</p>

        {this.loading ? (
          <p className="CloginAccounts-loading">{app.translator.trans(`${EXT}.forum.accounts.loading`)}</p>
        ) : (
          <ul className="CloginAccounts-list">
            {this.providers.map((provider) => (
              <li className="CloginAccounts-item">
                <span className="CloginAccounts-name">{provider.label}</span>
                {provider.linked ? (
                  <Button
                    className="Button Button--danger"
                    loading={this.busy === provider.type}
                    onclick={() => this.unlink(provider)}
                  >
                    {app.translator.trans(`${EXT}.forum.accounts.unlink_button`)}
                  </Button>
                ) : (
                  <a className="Button Button--primary" href={this.loginUrl(provider.type)} rel="nofollow">
                    {app.translator.trans(`${EXT}.forum.accounts.bind_button`)}
                  </a>
                )}
              </li>
            ))}
          </ul>
        )}
      </div>
    );
  }

  loginUrl(type) {
    const base = (app.forum.attribute('baseUrl') || '').replace(/\/+$/, '');
    const redirect = encodeURIComponent('/settings');

    return `${base}/clogin/login/${type}?redirect=${redirect}`;
  }

  load() {
    const base = (app.forum.attribute('baseUrl') || '').replace(/\/+$/, '');

    this.requestJson(`${base}/clogin/status`)
      .then((data) => {
        this.providers = (data && data.providers) || [];
      })
      .catch(() => {})
      .then(() => {
        this.loading = false;
        m.redraw();
      });
  }

  unlink(provider) {
    const base = (app.forum.attribute('baseUrl') || '').replace(/\/+$/, '');

    this.busy = provider.type;

    this.requestJson(`${base}/clogin/unlink`, { method: 'POST', body: { type: provider.type } })
      .then(() => this.load())
      .catch((error) => this.alert(error))
      .then(() => {
        this.busy = null;
        m.redraw();
      });
  }

  alert(error) {
    const known = ['not_linked', 'last_login_method', 'unknown_provider'];
    const show = (reason) => {
      const message =
        reason && known.indexOf(reason) !== -1
          ? app.translator.trans(`${EXT}.forum.accounts.errors.${reason}`)
          : app.translator.trans(`${EXT}.forum.accounts.errors.general`);

      app.alerts.show({ type: 'error' }, message);
    };

    // A request JSON body we threw ourselves, or Flarum's RequestError which
    // carries the failed Response.
    if (error && error.reason) {
      show(error.reason);
      return;
    }

    const response = error && (error.response || error);

    if (response && typeof response.json === 'function') {
      response
        .json()
        .then((data) => show(data && data.reason))
        .catch(() => show(null));
      return;
    }

    show(null);
  }

  requestJson(url, options) {
    return app.request(url, options).then((response) => {
      if (response && typeof response.json === 'function') {
        const status = response.status || 200;

        return response.json().then((data) => {
          if (status >= 400) {
            const error = new Error('Request failed');
            error.reason = data && data.reason;
            throw error;
          }

          return data;
        });
      }

      return response;
    });
  }
}
