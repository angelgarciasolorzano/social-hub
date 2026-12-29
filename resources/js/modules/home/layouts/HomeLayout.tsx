import type { JSX, PropsWithChildren, Ref } from "react";

import HomeHeader from "../components/header/HomeHeader";
import HomeSidebarLeft from "../components/sidebar/HomeSidebarLeft";
import HomeSidebarRight from "../components/sidebar/HomeSidebarRight";

interface HomeLayoutProps extends PropsWithChildren {
  contentRef?: Ref<HTMLDivElement>;
}

function HomeLayout({ children, contentRef }: HomeLayoutProps): JSX.Element {
  return (
    <div className="flex h-screen flex-col">
      <HomeHeader />

      <div className="flex flex-1 overflow-hidden">
        <HomeSidebarLeft />

        <div
          className="relative flex flex-1 flex-col overflow-y-auto px-3 py-4 lg:px-6"
          ref={contentRef}
          // eslint-disable-next-line react/no-unknown-property -- Inertia saves and restores the scroll of the elements with this attribute.
          scroll-region=""
        >
          {children}
        </div>

        <HomeSidebarRight />
      </div>
    </div>
  );
}

export default HomeLayout;
