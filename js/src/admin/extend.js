import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';

const EXT = 'yang1145-clogin-oauth';
const TYPES = ['qq', 'wx', 'alipay', 'sina', 'douyin', 'bilibili', 'google', 'microsoft', 'gitee', 'github'];

const t = (key, params) => app.translator.trans(`${EXT}.admin.${key}`, params || {}, true);

const admin = new Extend.Admin()
  .setting(
    () => ({
      setting: 'clogin.base_url',
      label: t('base_url_label'),
      help: t('base_url_help'),
      type: 'url',
      placeholder: 'https://auth.qimingidc.cn',
    }),
    100
  )
  .setting(
    () => ({
      setting: 'clogin.appid',
      label: t('appid_label'),
      help: t('appid_help'),
      type: 'text',
      placeholder: '10001',
    }),
    90
  )
  .setting(
    () => ({
      setting: 'clogin.appkey',
      label: t('appkey_label'),
      help: t('appkey_help'),
      type: 'password',
    }),
    80
  )
  .setting(
    () => ({
      setting: 'clogin.auto_register',
      label: t('auto_register_label'),
      help: t('auto_register_help'),
      type: 'boolean',
    }),
    70
  )
  .setting(
    () => ({
      setting: 'clogin.remember',
      label: t('remember_label'),
      help: t('remember_help'),
      type: 'boolean',
    }),
    60
  )
  .setting(
    () => ({
      setting: 'clogin.email_domain',
      label: t('email_domain_label'),
      help: t('email_domain_help'),
      type: 'text',
      placeholder: 'clogin.local',
    }),
    50
  );

TYPES.forEach((type, index) => {
  admin.setting(
    () => ({
      setting: `clogin.provider.${type}`,
      label: t(`providers.${type}`),
      type: 'boolean',
    }),
    10 - index
  );
});

export default [admin];
