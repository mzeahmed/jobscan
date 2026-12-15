import type {Page} from '@playwright/test';
import {type AnalyticsMock, emptyReport, handleAnalytics, type MockReport} from './mockAnalytics.ts';
import {type ApplicationsMock, handleApplications, type MockApplication} from './mockApplications.ts';
import {handleProspecting, type ProspectingMock} from './mockProspecting.ts';
import {handleJobs, type JobsMock, type MockJob} from './mockJobs.ts';

/** État de l'API simulée, modifiable pendant un test pour reproduire une panne ou une reprise. */
export interface ApiState {
  /** Une session est ouverte côté « serveur » (cookie de rafraîchissement valide). */
  session: boolean;
  /** Le rafraîchissement répond 503 (API indisponible). */
  unavailable: boolean;
  /** Le serveur n'a pas de compte ou de secret : le rafraîchissement répond 503 `auth_not_configured`. */
  notConfigured: boolean;
  /** Statut de la déconnexion (204 = confirmée). */
  logoutStatus: number;
  /** Corps JSON reçus par `POST /auth/login`. */
  logins: unknown[];
  /** Offres simulées et journal des requêtes (voir `mockJobs.ts`). */
  jobs: JobsMock;
  /** Candidatures simulées et journal des écritures (voir `mockApplications.ts`). */
  applications: ApplicationsMock;
  /** Rapport simulé et journal des fenêtres demandées (voir `mockAnalytics.ts`). */
  analytics: AnalyticsMock;
  /** Prospection simulée, désactivée par défaut (voir `mockProspecting.ts`). */
  prospecting: ProspectingMock;
}

export const ACCESS_TOKEN = 'jeton-d-acces-de-test';

const SESSION = {
  user: {id: '1', username: 'admin', roles: ['ROLE_USER']},
  access_token: ACCESS_TOKEN,
  token_type: 'Bearer',
  expires_in: 900
};

function success(data: Record<string, unknown>) {
  return {code: 'success', success: true, data: {message: 'OK', ...data}};
}

function failure(code: string, message: string) {
  return {code, success: false, data: {message}};
}

/**
 * Simule l'API Jobscan (contrat de docs/technical/API.md) : racine, connexion, rafraîchissement, déconnexion. Tout autre
 * chemin répond 404 dans l'enveloppe. Les polices Google sont neutralisées : les tests ne dépendent pas d'Internet.
 */
export async function mockApi(
  page: Page,
  initial: Partial<Omit<ApiState, 'jobs' | 'applications' | 'analytics' | 'prospecting'>> & {
    prospecting?: Partial<ProspectingMock>;
    jobs?: MockJob[];
    applications?: MockApplication[];
    cvVersions?: {id: string; label: string}[];
    report?: MockReport;
  } = {}
): Promise<ApiState> {
  const {jobs = [], applications = [], cvVersions = [], report = emptyReport(), prospecting = {}, ...rest} = initial;
  const state: ApiState = {
    session: false,
    unavailable: false,
    notConfigured: false,
    logoutStatus: 204,
    logins: [],
    jobs: {jobs, listQueries: [], writeStatus: 0, listStatus: 0, nextApplicationId: 100},
    applications: {
      applications,
      cvVersions,
      statusPosts: [],
      patches: [],
      listQueries: [],
      listStatus: 0,
      writeStatus: 0
    },
    analytics: {report, queries: [], status: 0},
    prospecting: {
      enabled: false,
      sireneKey: true,
      companies: [],
      runs: [],
      listQueries: [],
      patches: [],
      scans: 0,
      contactPosts: [],
      officerCalls: 0,
      oppositions: 0,
      outreach: [],
      outreachWrites: [],
      ...prospecting
    },
    ...rest
  };

  await page.route('https://fonts.googleapis.com/**', (route) =>
    route.fulfill({status: 200, contentType: 'text/css', body: ''})
  );

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname.replace(/^\/api\/v1/, '') || '/';
    const key = `${request.method()} ${path}`;

    switch (key) {
      case 'GET /':
        return route.fulfill({json: success({service: 'jobscan-api', version: 'v1'})});

      case 'POST /auth/refresh':
        if (state.notConfigured) {
          return route.fulfill({
            status: 503,
            json: failure('auth_not_configured', "L'authentification n'est pas configurée sur ce serveur.")
          });
        }

        if (state.unavailable) {
          return route.fulfill({
            status: 503,
            json: failure('service_unavailable', 'Service momentanément indisponible.')
          });
        }

        return state.session
          ? route.fulfill({json: success(SESSION)})
          : route.fulfill({status: 401, json: failure('unauthorized', 'Authentification requise.')});

      case 'POST /auth/login': {
        const body = request.postDataJSON() as {username?: string; password?: string};
        state.logins.push(body);

        if (body.username === 'verrouille') {
          return route.fulfill({
            status: 429,
            headers: {'Retry-After': '60'},
            json: failure('too_many_requests', 'Trop de tentatives : réessayez dans une minute.')
          });
        }

        if (body.username === 'admin' && body.password === 'secret') {
          state.session = true;

          return route.fulfill({json: success(SESSION)});
        }

        return route.fulfill({status: 401, json: failure('invalid_credentials', 'Identifiants invalides.')});
      }

      case 'POST /auth/logout':
        if (state.logoutStatus === 204) {
          state.session = false;

          return route.fulfill({status: 204});
        }

        return route.fulfill({
          status: state.logoutStatus,
          json: failure('internal_error', 'Erreur interne du serveur.')
        });

      default:
        if (
          (await handleJobs(state.jobs, route, request.method(), path, new URL(request.url()))) ||
          (await handleApplications(state.applications, route, request.method(), path, new URL(request.url()))) ||
          (await handleProspecting(state.prospecting, route, request.method(), path, new URL(request.url()))) ||
          (await handleAnalytics(state.analytics, route, request.method(), path, new URL(request.url())))
        ) {
          return;
        }

        return route.fulfill({status: 404, json: failure('not_found', 'Ressource introuvable.')});
    }
  });

  return state;
}
