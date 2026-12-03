import type { JSX } from "react";

import { Link, usePage } from "@inertiajs/react";

import { ArrowRight, X } from "lucide-react";

import { useAnnouncementDismiss } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import type { Announcement } from "@/modules/announcement/types/announcement";

import { Button } from "@/shared/components/shadcn/ui/button";

function AnnouncementBanner(): JSX.Element | null {
  const { props: pageProps } = usePage<Record<string, unknown>>();

  const { announcementsByDisplay, closeAnnouncement, t } = useAnnouncementDismiss(pageProps);

  const announcement = announcementsByDisplay.banner.at(0);

  if (announcement === undefined) {
    return null;
  }

  return (
    <div
      aria-label={t("announcement/system.region")}
      className="relative flex min-h-11 flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b bg-muted/70 px-14 py-2 text-sm backdrop-blur"
      role="region"
    >
      <span className="rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground">
        {t(`announcement/system.categories.${announcement.category}`)}
      </span>

      <span className="font-semibold" lang={announcement.locale}>
        {announcement.title}
      </span>

      <span
        className="text-muted-foreground [&_a]:underline [&_p]:inline"
        dangerouslySetInnerHTML={{ __html: announcement.bodyHtml }}
        lang={announcement.locale}
      />

      <AnnouncementBannerLink announcement={announcement} />

      <Button
        aria-label={t("announcement/system.close_named", { title: announcement.title })}
        className="absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground"
        onClick={() => {
          closeAnnouncement(announcement);
        }}
        size="icon-sm"
        type="button"
        variant="ghost"
      >
        <X />
      </Button>
    </div>
  );
}

interface AnnouncementBannerLinkProps {
  announcement: Announcement;
}

function AnnouncementBannerLink(props: AnnouncementBannerLinkProps): JSX.Element | null {
  const { announcement } = props;

  const { buttonLabel, buttonUrl } = announcement;

  if (buttonLabel === null || buttonUrl === null) {
    return null;
  }

  const linkClassName = "inline-flex items-center gap-1 font-semibold underline underline-offset-4";

  return buttonUrl.startsWith("/") ? (
    <Link className={linkClassName} href={buttonUrl} lang={announcement.locale}>
      {buttonLabel}
      <ArrowRight aria-hidden="true" className="size-3.5" />
    </Link>
  ) : (
    <a
      className={linkClassName}
      href={buttonUrl}
      lang={announcement.locale}
      rel="noopener noreferrer"
      target="_blank"
    >
      {buttonLabel}
      <ArrowRight aria-hidden="true" className="size-3.5" />
    </a>
  );
}

export default AnnouncementBanner;
