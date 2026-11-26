import type { JSX } from "react";

import AnnouncementDialog from "@/modules/announcement/components/AnnouncementDialog";
import AnnouncementStack from "@/modules/announcement/components/AnnouncementStack";
import { useAnnouncementDismiss } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import { useGuestDismissalSync } from "@/modules/announcement/hooks/useGuestDismissalSync";

interface SystemAnnouncementsProps {
  initialPageProps: Record<string, unknown>;
}

function SystemAnnouncements(props: SystemAnnouncementsProps): JSX.Element {
  const { initialPageProps } = props;

  const { announcementsByDisplay, closeAnnouncement, closeAnnouncements, isAuthenticated, t } =
    useAnnouncementDismiss(initialPageProps);

  useGuestDismissalSync(isAuthenticated);

  const shownDialogAnnouncement = announcementsByDisplay.dialog.at(0);

  return (
    <>
      {shownDialogAnnouncement === undefined ? (
        <AnnouncementStack
          announcements={announcementsByDisplay.toast}
          onClose={closeAnnouncement}
          onCloseAll={closeAnnouncements}
          t={t}
        />
      ) : (
        <AnnouncementDialog
          announcement={shownDialogAnnouncement}
          key={shownDialogAnnouncement.id}
          onClose={closeAnnouncement}
          t={t}
        />
      )}
    </>
  );
}

export default SystemAnnouncements;
