import PageBreadcrumb from "@/components/PageBreadcrumb/PageBreadcrumb";
import ProfilePage from "@/reference/pages/ProfilePage/ProfilePage";
import EventTimeline from "@/reference/components/EventTimeline/EventTimeline";
import Sitemap from "@/reference/components/Sitemap/Sitemap";
import Invoice from "@/reference/components/Invoice/Invoice";
import EmailTemplates from "@/reference/components/EmailTemplates/EmailTemplates";
import StatusPage from "@/components/StatusPage/StatusPage";
import FaqList from "@/reference/components/FaqList/FaqList";
import SearchResults from "@/components/SearchResults/SearchResults";
import FilteredGallery from "@/reference/components/FilteredGallery/FilteredGallery";
import PricingPlans from "@/reference/components/PricingPlans/PricingPlans";
import type { ExtrasDefinition } from "./Extras.types";
import "./Extras.css";
export default function Extras({
  page,
}: {
  page: ExtrasDefinition;
}): JSX.Element {
  if (page.kind === "maintenance" || page.kind === "coming-soon")
    return <StatusPage kind={page.kind} />;
  return (
    <section className="extrasPage" aria-label={page.title}>
      {page.kind !== "profile" && (
        <>
          <h4 className="extrasPage__title">{page.title}</h4>
          <PageBreadcrumb
            items={[
              { label: "Prospera", href: "#" },
              { label: "Extras", href: "#" },
              { label: page.title },
            ]}
          />
        </>
      )}
      {page.kind === "profile" && <ProfilePage />}
      {page.kind === "timeline" && <EventTimeline />}
      {page.kind === "sitemap" && <Sitemap />}
      {page.kind === "invoice" && <Invoice />}
      {page.kind === "email-template" && <EmailTemplates />}
      {page.kind === "faq" && <FaqList />}
      {page.kind === "search-result" && <SearchResults />}
      {page.kind === "gallery" && <FilteredGallery />}
      {page.kind === "pricing" && <PricingPlans />}
    </section>
  );
}
