import type { Theme } from 'vitepress';
import DefaultTheme from 'vitepress/theme';
import { h } from 'vue';
import Flow from './components/Flow.vue';
import FlowBranch from './components/FlowBranch.vue';
import FlowStep from './components/FlowStep.vue';
import HeaderActions from './components/HeaderActions.vue';
import HeaderLinks from './components/HeaderLinks.vue';
import PageBar from './components/PageBar.vue';
import PageMeta from './components/PageMeta.vue';
import SearchDiscover from './components/SearchDiscover.vue';
import Steps from './components/Steps.vue';
import Walkthrough from './components/Walkthrough.vue';
import './style.css';

export default {
    extends: DefaultTheme,
    Layout: () =>
        h(DefaultTheme.Layout, null, {
            'nav-bar-content-before': () => h(HeaderLinks),
            'nav-bar-content-after': () => h(HeaderActions),
            'doc-before': () => h(PageBar),
            'aside-outline-after': () => h(PageMeta),
            'layout-bottom': () => h(SearchDiscover),
        }),
    enhanceApp({ app }) {
        app.component('Flow', Flow);
        app.component('FlowBranch', FlowBranch);
        app.component('FlowStep', FlowStep);
        app.component('Steps', Steps);
        app.component('Walkthrough', Walkthrough);
    },
} satisfies Theme;
