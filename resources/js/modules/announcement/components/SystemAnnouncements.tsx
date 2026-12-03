import type { JSX } from "react";

import AnnouncementCornerCard from "@/modules/announcement/components/card/AnnouncementCornerCard";
import AnnouncementDialog from "@/modules/announcement/components/dialog/AnnouncementDialog";
import AnnouncementStack from "@/modules/announcement/components/stack/AnnouncementStack";
import { useAnnouncementDismiss } from "@/modules/announcement/hooks/useAnnouncementDismiss";

interface SystemAnnouncementsProps {
  initialPageProps: Record<string, unknown>;
}

function SystemAnnouncements(props: SystemAnnouncementsProps): JSX.Element | null {
  const { initialPageProps } = props;

  const { announcementsByDisplay, closeAnnouncement, closeAnnouncements, t } =
    useAnnouncementDismiss(initialPageProps);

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

  const shownCornerCard = announcementsByDisplay.card.at(0);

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
