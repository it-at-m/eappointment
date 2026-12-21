/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly SHOW_CITIZEN_LOGIN?: string;
  readonly VITE_SHOW_CITIZEN_LOGIN?: string;
  readonly VITE_USE_LOCAL_CITIZEN_LOGIN?: string;
  readonly VITE_DBS_LOGIN_LOADER_URL?: string;
  readonly VITE_KC_URL?: string;
  readonly VITE_KC_REALM?: string;
  readonly VITE_KC_CLIENT_ID?: string;
  readonly VITE_NODE_ENV?: string;
  readonly VITE_GIT_COMMIT?: string;
  readonly VITE_GIT_REF?: string;
  readonly VITE_NODE_VERSION?: string;
  readonly ZMS_CITIZENAPI_PLACEHOLDER_EMAIL?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}

declare module "*.vue" {
  import type { DefineComponent } from "vue";
  const component: DefineComponent<{}, {}, any>;
  export default component;
}
