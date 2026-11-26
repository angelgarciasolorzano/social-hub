import { type JSX, useEffect, useState } from "react";

import { router } from "@inertiajs/react";

import AnnouncementCornerCard from "@/modules/announcement/components/AnnouncementCornerCard";
import AnnouncementDialog from "@/modules/announcement/components/AnnouncementDialog";
import AnnouncementStack from "@/modules/announcement/components/AnnouncementStack";
import { useAnnouncementDismiss } from "@/modules/announcement/hooks/useAnnouncementDismiss";

const PAGES_WITH_FEED_CARD: ReadonlySet<string> = new Set<string>(["home/Home"]);

interface SystemAnnouncementsProps {
  initialComponent: string;
  initialPageProps: Record<string, unknown>;
}

function SystemAnnouncements(props: SystemAnnouncementsProps): JSX.Element | null {
  const { initialComponent, initialPageProps } = props;

  const [component, setComponent] = useState<string>(initialComponent);

  const { announcementsByDisplay, closeAnnouncement, closeAnnouncements, t } =
    useAnnouncementDismiss(initialPageProps);

  useEffect(() => {
    return router.on("navigate", (event) => {
      setComponent(event.detail.page.component);
    });
  }, []);

  const shownDialogAnnouncement = announcementsByDisplay.dialog.at(0);

  if (shownDialogAnnouncement !== undefined) {
    return (
      <AnnouncementDialog
        announcement={shownDialogAnnouncement}
        key={shownDialogAnnouncement.id}
        onClose={closeAnnouncement}
        t={t}
      />
    );
  }

  const shownCornerCard = PAGES_WITH_FEED_CARD.has(component)
    ? undefined
    : announcementsByDisplay.card.at(0);

  return (
    <>
      <AnnouncementStack
        announcements={announcementsByDisplay.toast}
        onClose={closeAnnouncement}
        onCloseAll={closeAnnouncements}
        t={t}
      />

      {shownCornerCard !== undefined && (
        <AnnouncementCornerCard
          announcement={shownCornerCard}
          key={shownCornerCard.id}
          onClose={closeAnnouncement}
          t={t}
        />
      )}
    </>
  );
}

export default SystemAnnouncements;
