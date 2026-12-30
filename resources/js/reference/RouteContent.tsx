import { lazy } from 'react';
import { pages } from '@/reference/pages/Pages/Pages.data';
import { extras } from '@/reference/pages/Extras/Extras.data';
import { applications } from '@/reference/pages/Applications/Applications.data';
import { layouts } from '@/reference/pages/Layouts/Layouts.data';
import { crmPages } from '@/reference/pages/Crm/Crm.data';
import { ecommercePages } from '@/reference/pages/Ecommerce/Ecommerce.data';

const DashboardOne = lazy(() => import('@/reference/pages/DashboardOne/DashboardOne'));
const DashboardThree = lazy(() => import('@/reference/pages/DashboardThree/DashboardThree'));
const DashboardTwo = lazy(() => import('@/reference/pages/DashboardTwo/DashboardTwo'));
const Buttons = lazy(() => import('@/reference/pages/Buttons/Buttons'));
const Panels = lazy(() => import('@/reference/pages/Panels/Panels'));
const Portlets = lazy(() => import('@/reference/pages/Portlets/Portlets'));
const CheckboxRadio = lazy(() => import('@/reference/pages/CheckboxRadio/CheckboxRadio'));
const TabsPage = lazy(() => import('@/reference/pages/TabsPage/TabsPage'));
const Modals = lazy(() => import('@/reference/pages/Modals/Modals'));
const ProgressBars = lazy(() => import('@/reference/pages/ProgressBars/ProgressBars'));
const Notifications = lazy(() => import('@/reference/pages/Notifications/Notifications'));
const Images = lazy(() => import('@/reference/pages/Images/Images'));
const Carousels = lazy(() => import('@/reference/pages/Carousels/Carousels'));
const BootstrapElements = lazy(() => import('@/reference/pages/BootstrapElements/BootstrapElements'));
const Typography = lazy(() => import('@/reference/pages/Typography/Typography'));
const ComponentsGrid = lazy(() => import('@/reference/pages/ComponentsGrid/ComponentsGrid'));
const ComponentsWidgets = lazy(() => import('@/reference/pages/ComponentsWidgets/ComponentsWidgets'));
const ComponentsNestable = lazy(() => import('@/reference/pages/ComponentsNestable/ComponentsNestable'));
const ComponentsRangeSliders = lazy(() => import('@/reference/pages/ComponentsRangeSliders/ComponentsRangeSliders'));
const ComponentsAnimation = lazy(() => import('@/reference/pages/ComponentsAnimation/ComponentsAnimation'));
const ComponentsSweetAlert = lazy(() => import('@/reference/pages/ComponentsSweetAlert/ComponentsSweetAlert'));
const IconsPage = lazy(() => import('@/reference/pages/IconsPage/IconsPage'));
const FormAdvanced = lazy(() => import('@/reference/pages/FormAdvanced/FormAdvanced'));
const FormElements = lazy(() => import('@/reference/pages/FormElements/FormElements'));
const FormPickers = lazy(() => import('@/reference/pages/FormPickers/FormPickers'));
const FormWizardPage = lazy(() => import('@/reference/pages/FormWizardPage/FormWizardPage'));
const FormMasks = lazy(() => import('@/reference/pages/FormMasks/FormMasks'));
const SummernotePage = lazy(() => import('@/reference/pages/SummernotePage/SummernotePage'));
const WysiwigPage = lazy(() => import('@/reference/pages/WysiwigPage/WysiwigPage'));
const TablesPage = lazy(() => import('@/reference/pages/TablesPage/TablesPage'));
const ChartsPage = lazy(() => import('@/reference/pages/ChartsPage/ChartsPage'));
const MapsPage = lazy(() => import('@/reference/pages/MapsPage/MapsPage'));
const ImageCropPage = lazy(() => import('@/reference/pages/ImageCropPage/ImageCropPage'));
const UploadsPage = lazy(() => import('@/reference/pages/UploadsPage/UploadsPage'));
const XEditablePage = lazy(() => import('@/reference/pages/XEditablePage/XEditablePage'));
const FormValidation = lazy(() => import('@/reference/pages/FormValidation/FormValidation'));
const Pages = lazy(() => import('@/reference/pages/Pages/Pages'));
const Extras = lazy(() => import('@/reference/pages/Extras/Extras'));
const Applications = lazy(() => import('@/reference/pages/Applications/Applications'));
const Layouts = lazy(() => import('@/reference/pages/Layouts/Layouts'));
const Crm = lazy(() => import('@/reference/pages/Crm/Crm'));
const Ecommerce = lazy(() => import('@/reference/pages/Ecommerce/Ecommerce'));

const staticPages: Readonly<Record<string, React.ComponentType>> = {
  'dashboard-2': DashboardTwo,
  'dashboard-3': DashboardThree,
  'dashboard-1': DashboardOne,
  'ui-buttons': Buttons,
  'ui-panels': Panels,
  'ui-portlets': Portlets,
  'ui-checkbox-radio': CheckboxRadio,
  'ui-tabs': TabsPage,
  'ui-modals': Modals,
  'ui-progressbars': ProgressBars,
  'ui-notification': Notifications,
  'ui-images': Images,
  'ui-carousel': Carousels,
  'ui-bootstrap': BootstrapElements,
  'ui-typography': Typography,
  'components-grid': ComponentsGrid,
  'components-widgets': ComponentsWidgets,
  'components-nestable': ComponentsNestable,
  'components-range-sliders': ComponentsRangeSliders,
  'components-animation': ComponentsAnimation,
  'components-sweet-alert': ComponentsSweetAlert,
  'form-elements': FormElements,
  'form-advanced': FormAdvanced,
  'form-pickers': FormPickers,
  'form-validation': FormValidation,
  'form-wizard': FormWizardPage,
  'form-mask': FormMasks,
  'form-summernote': SummernotePage,
  'form-wysiwig': WysiwigPage,
  'form-image-crop': ImageCropPage,
  'form-uploads': UploadsPage,
  'form-xeditable': XEditablePage,
};

export default function RouteContent({ pathname, pageKey }: { pathname: string; pageKey: string }) {
  const filename = pathname.split('/').pop() ?? '';
  const page = pages[filename];
  const extra = extras[filename];
  const application = applications[filename];
  const layout = layouts[filename];
  const crm = crmPages[filename];
  const ecommerce = ecommercePages[filename];

  if (page) return <Pages key={page.key} page={page} />;
  if (extra) return <Extras key={extra.key} page={extra} />;
  if (application) return <Applications key={application.kind} page={application} />;
  if (layout) return <Layouts key={layout.key} page={layout} />;
  if (crm) return <Crm key={crm.key} page={crm} />;
  if (ecommerce) return <Ecommerce key={ecommerce.key} page={ecommerce} />;

  if (pageKey.startsWith('icons-')) return <IconsPage pageKey={pageKey} />;
  if (pageKey.startsWith('chart-')) return <ChartsPage key={pageKey} variant={pageKey.slice(6)} />;
  if (pageKey.startsWith('tables-')) return <TablesPage key={pageKey} variant={pageKey.slice(7)} />;
  if (pageKey === 'map-google') return <MapsPage variant="google" />;
  if (pageKey === 'map-vector') return <MapsPage variant="vector" />;

  const Page = staticPages[pageKey];
  return Page ? <Page /> : null;
}
